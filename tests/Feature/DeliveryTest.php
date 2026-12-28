<?php

namespace Tests\Feature;

use App\Automations\Engine;
use App\Automations\Templates;
use App\Couriers\Companies\DemoA;
use App\Couriers\StatusNews;
use App\Couriers\TestCourier;
use App\Enums\CourierFeature;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\ParcelRefused;
use App\Exceptions\RateLimited;
use App\Exceptions\WrongAccess;
use App\Jobs\AskParcel;
use App\Jobs\CancelParcel;
use App\Jobs\CheckCourier;
use App\Jobs\SendDemoUpdate;
use App\Livewire\ConnectCourier;
use App\Livewire\CourierChoice;
use App\Livewire\CourierCities;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\CityRule;
use App\Models\Connection;
use App\Models\CourierCity;
use App\Models\DemoParcel;
use App\Models\Order;
use App\Models\OrderStep;
use App\Models\Parcel;
use App\Models\ParcelUpdate;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Couriers\SpyCourier;
use Tests\TestCase;

/** From the confirmed order to the delivery, through Redis and a real worker, with a fake clock. */
class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const A = ['key' => 'fausse-cle-a'];

    private const B = ['key' => 'fausse-cle-b', 'customer_number' => '4210'];

    private Seller $seller;

    private Connection $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        config(['queue.default' => 'redis']);
        Queue::connection('redis')->clear('default');
        Http::preventStrayRequests();
        $this->seller = $this->newSeller();
        $this->store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x']]);
        Templates::activate(Templates::for('confirm_ship'));
    }

    protected function tearDown(): void
    {
        Queue::connection('redis')->clear('default');
        parent::tearDown();
    }

    private function newSeller(): Seller
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'setup_step' => 5])->fresh();
        $this->actingAs($seller);

        return $seller;
    }

    private function connect(string $company, array $access = ['key' => 'fausse-cle']): Connection
    {
        $connection = Connection::create(['kind' => 'courier', 'company' => $company, 'credentials' => $access]);
        CheckCourier::dispatch($this->seller->id, $connection->id, true);
        $this->work();
        $this->assertSame('connected', $connection->fresh()->state()->value);

        return $connection->fresh();
    }

    private function confirmed(string $number = 'EL-1', array $with = []): Order
    {
        $order = app(OrderFlow::class)->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat',
            'address' => '1 rue de l’Exemple', 'total' => '199.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']],
            'isTest' => false, ...$with,
        ]), $this->store->id);
        $this->work();
        app(OrderFlow::class)->customerReplied($order, true);
        $this->work();

        return $order->fresh();
    }

    private function work(): void
    {
        auth()->logout();
        $this->artisan('queue:work', ['connection' => 'redis', '--stop-when-empty' => true, '--sleep' => 0]);
        $this->actingAs($this->seller->fresh());
    }

    private function schedule(string $wait = '+1 minute'): void
    {
        $this->travelTo(now()->modify($wait));
        auth()->logout();
        $this->artisan('couriers:ask');
        $this->work();
    }

    /** What Livreur Démo A sends, delivered to our real address without the network. */
    private function send(DemoParcel $parcel, string $key = self::A['key'], ?string $to = null)
    {
        $update = DemoA::update($key, $parcel);
        auth()->logout();
        $headers = collect($update['headers'])->mapWithKeys(fn ($value, $name) => ['HTTP_'.str_replace('-', '_', strtoupper($name)) => $value])->all();
        $response = $this->call('POST', $to ?? parse_url($parcel->updates_to, PHP_URL_PATH), server: ['CONTENT_TYPE' => 'application/json', ...$headers], content: $update['body']);
        $this->actingAs($this->seller->fresh());
        $this->work();

        return $response;
    }

    private function move(DemoParcel $parcel, string $word, string $wait = '+1 hour'): DemoParcel
    {
        $this->travelTo(now()->modify($wait));
        $parcel->update(['word' => $word, 'moves' => $parcel->moves + 1, 'moved_at' => now()]);

        return $parcel;
    }

    // The two simulated companies, from start to end

    public function test_company_a_sends_its_news_until_the_delivery(): void
    {
        $this->connect('demo_a', self::A);
        Templates::activate(Templates::for('out_for_delivery'));
        $order = $this->confirmed();
        $this->assertSame(OrderStatus::ParcelCreated, $order->status);
        $demo = DemoParcel::sole();
        $this->assertSame([$demo->tracking_number, 'Livreur Démo A'], [$order->tracking_number, OrderStep::where('type', 'parcel_created')->sole()->detail]);

        foreach (['PICKED_UP' => 'shipped', 'IN_TRANSIT' => 'shipped', 'OUT_FOR_DELIVERY' => 'out_for_delivery', 'FAILED' => 'refused', 'DELIVERED' => 'delivered', 'RETURNED' => 'returned'] as $word => $status) {
            $this->send($this->move($demo, $word))->assertOk();
            $this->assertSame([$status, $word], [$order->fresh()->status->value, Parcel::sole()->original_status]);
        }
        $this->assertSame(['picked_up', 'in_transit', 'out_for_delivery', 'delivery_failed', 'delivered', 'returned'],
            OrderStep::where('source', 'courier')->where('type', '!=', 'parcel_created')->oldest('id')->pluck('type')->all());
        $this->assertSame('OUT_FOR_DELIVERY', OrderStep::where('type', 'out_for_delivery')->sole()->detail);
        $this->assertSame(1, OrderStep::where('type', 'info_sent')->count(), 'the customer was told once');
        // It is never asked
        $this->schedule('+1 day');
        $this->assertNull(Parcel::sole()->ask_at);
    }

    public function test_company_b_is_asked_on_a_schedule_until_the_delivery(): void
    {
        $this->connect('demo_b', self::B);
        Templates::activate(Templates::for('delivery_failed'));
        $order = $this->confirmed(with: ['city' => 'fès']);
        $demo = DemoParcel::sole();
        $words = ['Ramassé' => 'shipped', 'Au dépôt' => 'shipped', 'Chez le livreur' => 'out_for_delivery', 'Client absent' => 'refused'];
        foreach ($words as $word => $status) {
            $demo->update(['word' => $word]);
            $this->schedule();
            $this->schedule();
            $this->assertSame([$status, $word], [$order->fresh()->status->value, Parcel::sole()->original_status]);
        }
        $this->assertSame(4, ParcelUpdate::count(), 'the same answer twice is saved once');
        $this->assertSame(1, Alert::count());

        // A second visit, refused again, then delivered
        foreach (['Chez le livreur', 'Client absent', 'Chez le livreur', 'Remis au client'] as $word) {
            $demo->update(['word' => $word]);
            $this->schedule();
        }
        $this->assertSame('delivered', $order->fresh()->status->value);
        $this->assertSame(8, ParcelUpdate::where('applied', true)->count());
        $this->assertSame(1, Alert::count());
        $this->schedule('+8 days');
        $this->assertNull(Parcel::sole()->ask_at, 'nobody asks forever');
    }

    // Repeated, late, unknown and forged news

    public function test_repeated_and_late_news_changes_nothing(): void
    {
        $this->connect('demo_a', self::A);
        Templates::activate(Templates::for('out_for_delivery'));
        $order = $this->confirmed();
        $picked = $this->move(DemoParcel::sole(), 'PICKED_UP')->replicate();
        $out = $this->move(DemoParcel::sole(), 'OUT_FOR_DELIVERY');

        $this->send($out)->assertOk();
        $this->send($out)->assertOk();
        $this->send($picked)->assertOk();
        $this->send($picked)->assertOk();

        $this->assertSame([OrderStatus::OutForDelivery, 'OUT_FOR_DELIVERY'], [$order->fresh()->status, Parcel::sole()->original_status]);
        $this->assertSame([[true, 'OUT_FOR_DELIVERY'], [false, 'PICKED_UP']], ParcelUpdate::oldest('id')->get()->map(fn ($u) => [$u->applied, $u->original_status])->all());
        $this->assertSame(1, OrderStep::where('type', 'info_sent')->count());
        $this->assertSame(0, OrderStep::where('type', 'picked_up')->count());
    }

    public function test_an_unknown_word_is_kept_and_the_parcel_continues(): void
    {
        $spy = SpyCourier::register();
        $this->connect('spy');
        $order = $this->confirmed();
        $spy->answer = fn ($number) => new StatusNews($number, ParcelStatus::Unknown, 'Bloqué à la douane');
        $this->schedule('+15 minutes');
        $this->assertSame([OrderStatus::ParcelCreated, 'Bloqué à la douane'], [$order->fresh()->status, Parcel::sole()->original_status]);
        $this->assertSame('Bloqué à la douane', OrderStep::where('type', 'courier_news')->sole()->detail);

        $spy->answer = fn ($number) => new StatusNews($number, ParcelStatus::Delivered, 'ok');
        $this->schedule('+15 minutes');
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        // Without a time, an old word cannot win
        $spy->answer = fn ($number) => new StatusNews($number, ParcelStatus::InTransit, 'route');
        $this->schedule('+2 days');
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
    }

    public function test_forged_news_is_refused(): void
    {
        $this->connect('demo_a', self::A);
        $order = $this->confirmed();
        $demo = $this->move(DemoParcel::sole(), 'DELIVERED');
        $this->send($demo, 'autre-cle')->assertUnauthorized();
        $this->send($demo, to: '/livreur/inconnu/statuts')->assertNotFound();
        $this->send($demo, to: '/livreur/'.$this->store->public_id.'/statuts')->assertNotFound();
        $b = $this->connect('demo_b', self::B);
        $this->send($demo, self::B['key'], '/livreur/'.$b->public_id.'/statuts')->assertNotFound();
        $demo->forceFill(['tracking_number' => 'DA-INCONNU', 'reference' => 'MF-0']);
        $this->send($demo)->assertNotFound();
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
        $this->assertNull(Connection::courier('demo_a')->problem);
    }

    // Problems while creating

    public function test_a_timeout_never_creates_a_second_parcel_nor_changes_company_and_the_first_one_can_be_found(): void
    {
        $spy = SpyCourier::register();
        $a = $this->connect('demo_a', self::A);
        $this->connect('spy');
        $a->update(['credentials' => ['key' => 'PANNE']]);
        $order = $this->confirmed();

        $this->assertSame([1, 'uncertain'], [DemoParcel::count(), Parcel::sole()->status]);
        $this->assertStringContainsString('créé chez Livreur Démo A. Il faut le vérifier', Alert::sole()->text);
        $this->seller->update(['courier' => 'spy']);
        app(Engine::class)->resumeBlocked();
        $this->artisan('automations:recover');
        $this->schedule('+1 day');
        $this->assertSame([1, []], [DemoParcel::count(), $spy->made]);

        // The company speaks about it: the first parcel did exist.
        $a->update(['credentials' => self::A]);
        $this->send($this->move(DemoParcel::sole(), 'PICKED_UP'))->assertOk();
        $this->assertSame([OrderStatus::Shipped, DemoParcel::sole()->tracking_number], [$order->fresh()->status, $order->fresh()->tracking_number]);
        $this->assertNotNull(Alert::sole()->done_at);
    }

    public function test_a_wrong_key_stops_everything_until_it_is_corrected(): void
    {
        $spy = SpyCourier::register();
        $connection = $this->connect('spy');
        $calls = 0;
        $spy->before = function () use (&$calls) {
            $calls++;
            throw new WrongAccess;
        };
        $first = $this->confirmed('EL-1');
        $second = $this->confirmed('EL-2');
        $this->schedule('+1 day');
        $this->assertSame(1, $calls, 'a refused key is not tried again');
        $this->assertSame(['rejected', 2], [$connection->fresh()->problem, AutomationRun::where('status', 'blocked')->count()]);
        $this->assertSame(2, Alert::whereNull('done_at')->count());
        $this->get('/')->assertSee('Livreur Espion refuse votre clé')->assertSee(__('alerts.links.courier_rejected'));

        $spy->before = null;
        Livewire::test(ConnectCourier::class)->call('choose', 'spy')->set('access.key', 'nouvelle-cle')->call('check');
        $this->work();
        $this->assertSame([OrderStatus::ParcelCreated, OrderStatus::ParcelCreated], [$first->fresh()->status, $second->fresh()->status]);
        $this->assertEqualsCanonicalizing(["MF-{$first->id}", "MF-{$second->id}"], $spy->made);
        $this->assertSame(0, Alert::whereNull('done_at')->count());
    }

    public function test_too_many_requests_leaves_the_company_alone_for_the_time_it_asks(): void
    {
        $spy = SpyCourier::register();
        $this->connect('spy');
        $calls = 0;
        $spy->before = function () use (&$calls) {
            $calls++;
            throw new RateLimited(300);
        };
        $first = $this->confirmed('EL-1');
        $second = $this->confirmed('EL-2');
        $this->assertSame(1, $calls, 'the second order waits without asking');
        $spy->before = null;
        $this->schedule('+299 seconds');
        $this->assertSame([], $spy->made);
        $this->schedule('+1 second');
        $this->assertCount(2, $spy->made);
        $this->assertSame([OrderStatus::ParcelCreated, OrderStatus::ParcelCreated], [$first->fresh()->status, $second->fresh()->status]);

        // The same while asking for statuses
        $spy->answer = fn () => throw new RateLimited(3600);
        $this->schedule('+15 minutes');
        $asked = $spy->asked;
        $this->schedule('+15 minutes');
        $this->schedule('+15 minutes');
        $this->assertSame($asked, $spy->asked);
        $spy->answer = fn ($number) => new StatusNews($number, ParcelStatus::PickedUp, 'pris');
        $this->schedule('+1 hour');
        $this->assertSame(OrderStatus::Shipped, $first->fresh()->status);
    }

    public function test_a_status_that_cannot_be_read_is_asked_again_later(): void
    {
        $spy = SpyCourier::register();
        $connection = $this->connect('spy');
        $order = $this->confirmed();
        $spy->answer = fn () => throw new NoAnswer;
        $this->schedule('+15 minutes');
        $this->assertNull($connection->fresh()->problem);
        $spy->answer = fn () => throw new WrongAccess;
        $this->schedule('+15 minutes');
        $this->assertSame('rejected', $connection->fresh()->problem);
        $asked = $spy->asked;
        $this->schedule('+15 minutes');
        $this->assertSame($asked, $spy->asked);
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
    }

    public function test_a_refused_parcel_is_explained_and_not_repeated(): void
    {
        $spy = SpyCourier::register();
        $this->connect('spy');
        $spy->before = fn () => throw new ParcelRefused;
        $this->confirmed();
        $this->schedule('+1 day');
        $this->assertSame([], $spy->made);
        $this->assertStringContainsString('Livreur Espion refuse le colis', Alert::sole()->text);
        $this->assertSame(0, Parcel::count());
    }

    #[DataProvider('cancelling')]
    public function test_an_order_cancelled_during_the_creation_cancels_the_parcel(bool $supported, bool $refused, string $status): void
    {
        $spy = SpyCourier::register();
        $spy->features = $supported ? $spy->features : [CourierFeature::Cities];
        $this->connect('spy');
        $spy->before = function () use ($spy, $refused) {
            app(OrderFlow::class)->cancel(Order::sole());
            $spy->before = $refused ? fn () => throw new ParcelRefused : null;
        };
        $order = $this->confirmed();
        $this->work();
        $this->assertSame([OrderStatus::Cancelled, $status], [$order->fresh()->status, Parcel::sole()->status]);
        $this->assertSame($status === 'cancelled' ? 1 : 0, count($spy->cancelled));
        $this->assertSame($status === 'cancelled' ? 0 : 1, Alert::where('key', 'problem:parcel_after_cancel')->count());

        CancelParcel::dispatch($this->seller->id, Parcel::sole()->id);
        $this->work();
        $this->assertLessThanOrEqual(1, count($spy->cancelled));
    }

    public static function cancelling(): array
    {
        return ['cancelled' => [true, false, 'cancelled'], 'refused' => [true, true, 'created'], 'not offered' => [false, false, 'created']];
    }

    // Choosing the company

    public function test_the_company_is_the_automations_then_the_citys_then_the_usual_one(): void
    {
        $spies = [];
        foreach (['usual', 'city', 'fixed'] as $code) {
            $spies[$code] = SpyCourier::register($code, "Livreur $code");
            $this->connect($code);
        }
        $this->assertSame('usual', $this->seller->fresh()->courier, 'the first one connected');
        Livewire::test(CourierChoice::class)->set(['city' => 'FES', 'cityCompany' => 'city'])->call('addCity')->assertHasNoErrors()->assertSee('FES');

        $this->confirmed('EL-1', ['city' => 'Rabat']);
        $this->confirmed('EL-2', ['city' => 'Fès']);
        Automation::sole()->publish(['start' => ['event' => 'order_received'], 'steps' => [
            ['do' => 'ask', 'text' => 'Oui ?', 'yes' => 'Oui', 'no' => 'Non', 'wait_for_answer' => true], ['do' => 'create_parcel', 'courier' => 'fixed'],
        ]]);
        $this->confirmed('EL-3', ['city' => 'Fès']);
        $this->assertSame(['usual' => 1, 'city' => 1, 'fixed' => 1], array_map(fn ($spy) => count($spy->made), $spies));

        Livewire::test(CourierChoice::class)->set('usual', 'city')->call('saveUsual')->call('removeCity', CityRule::sole()->id)
            ->set('usual', 'demo_a')->call('saveUsual')->assertHasErrors('usual');
        $this->assertSame(['city', 0], [$this->seller->fresh()->courier, CityRule::count()]);

        $this->expectException(ValidationException::class);
        Automation::sole()->publish(['start' => ['event' => 'customer_confirmed'], 'steps' => [['do' => 'create_parcel', 'courier' => 'inconnu']]]);
    }

    public function test_an_order_waits_for_its_company_instead_of_using_another(): void
    {
        $usual = SpyCourier::register('usual');
        $this->connect('usual');
        $other = SpyCourier::register('other', 'Livreur Absent');
        CityRule::create(['city_key' => 'rabat', 'city' => 'Rabat', 'company' => 'other']);
        $order = $this->confirmed();
        $this->assertSame([[], []], [$usual->made, $other->made]);
        $this->assertStringContainsString('Livreur Absent n’est pas connecté', Alert::sole()->text);
        $this->connect('other');
        $this->assertSame([[], ["MF-{$order->id}"]], [$usual->made, $other->made]);
    }

    public function test_test_orders_never_reach_a_real_company(): void
    {
        $spy = SpyCourier::register();
        $spy->simulated = false;
        $this->connect('spy');
        $order = $this->confirmed(with: ['isTest' => true]);
        $this->assertSame([[], 'TEST-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)], [$spy->made, $order->tracking_number]);
        $this->assertSame(TestCourier::CODE, Parcel::sole()->company);
        $this->confirmed('EL-2');
        $this->assertCount(1, $spy->made);
    }

    // Cities

    public function test_an_unrecognised_city_waits_until_the_seller_chooses_once(): void
    {
        $spy = SpyCourier::register();
        $this->connect('spy');
        $first = $this->confirmed('EL-1', ['city' => 'Casablanca']);
        $this->assertSame([[], 'blocked'], [$spy->made, AutomationRun::sole()->status->value]);
        $this->get('/')->assertSee('Livreur Espion ne reconnaît pas la ville')->assertSee(__('alerts.links.city_unknown'));
        $this->get('/reglages/connexions')->assertSee('(1)');

        $id = CourierCity::sole()->id;
        $page = Livewire::test(CourierCities::class)->assertSee('Casablanca')->assertSee('Grand Casa');
        $page->call('save', $id)->assertHasErrors("choice.$id")->assertSee('Choisissez-en une dans la liste');
        $page->set("choice.$id", 'zzz')->call('save', $id)->assertHasErrors("choice.$id");
        $page->set("choice.$id", 'c')->call('save', $id)->assertHasNoErrors()->assertSee('Casablanca est reconnue.');
        $this->work();
        $this->assertSame([OrderStatus::ParcelCreated, 'c'], [$first->fresh()->status, $spy->requests[0]->city]);
        $this->assertSame(0, Alert::whereNull('done_at')->count());

        $this->confirmed('EL-2', ['city' => 'CASABLANCA ']);
        $this->confirmed('EL-3', ['city' => 'fes']);
        $this->assertSame(['c', 'c', 'f'], array_column($spy->requests, 'city'));
        // Each company has its own names
        $this->connect('demo_b', self::B);
        $this->seller->update(['courier' => 'demo_b']);
        $this->confirmed('EL-4', ['city' => 'Casablanca']);
        $this->assertSame(1, CourierCity::where('company', 'demo_b')->whereNull('courier_city_id')->count());
    }

    public function test_a_city_can_be_chosen_while_the_company_is_disconnected(): void
    {
        $spy = SpyCourier::register();
        $this->connect('spy');
        $this->confirmed('EL-1', ['city' => 'Casablanca']);
        // A new key that got no answer yet
        Connection::courier('spy')->update(['verified_at' => null, 'problem' => 'unavailable']);
        $id = CourierCity::sole()->id;
        Livewire::test(CourierCities::class)->assertDontSee(__('couriers.cities.empty_title'))->set("choice.$id", 'c')->call('save', $id)
            ->assertSee(__('couriers.cities.waits', ['company' => 'Livreur Espion']))->assertDontSee(__('couriers.cities.continues'));
        $this->work();
        $this->assertSame([], $spy->made);
        Connection::courier('spy')->succeeded();
        app(Engine::class)->resumeBlocked();
        $this->work();
        $this->assertCount(1, $spy->made);
    }

    // Company C: proof that a new company needs nothing else

    public function test_a_company_that_offers_almost_nothing_works_without_any_other_change(): void
    {
        $c = SpyCourier::register('company_c', 'Livreur C');
        $c->features = [];
        $this->get('/reglages/livreurs/connecter')->assertSee('Livreur C')->assertDontSee('Clé Livreur C');
        $this->get('/reglages/livreurs/connecter?livreur=company_c')->assertSee('Clé Livreur C');
        Livewire::test(ConnectCourier::class)->call('choose', 'company_c')->set('access.key', 'cle-c')->call('check');
        $this->work();
        $this->get('/reglages/connexions')->assertSee('Livreur C');
        $this->get('/reglages/livreurs')->assertSee('Livreur C');
        $order = $this->confirmed(with: ['city' => 'Village sans liste']);
        $this->assertSame([[], 'Confirmée'], [$c->requests, $order->status->label()], 'nobody recognises this city yet');
        // The seller looks at it and keeps it.
        $this->assertTrue(app(OrderFlow::class)->correct($order, $order->customer_name, $order->customer_phone, 'Village sans liste', $order->address));
        $this->work();
        $order->refresh();
        $this->assertSame([OrderStatus::ParcelCreated, 'Village sans liste'], [$order->status, $c->requests[0]->city]);
        $this->schedule('+1 day');
        $this->assertSame(0, $c->asked);
    }

    /** Company names may appear only in their own class, the list of companies and their own tests. */
    public function test_nothing_else_knows_company_b(): void
    {
        $found = [];
        foreach (['app', 'config', 'lang', 'resources/views', 'routes', 'database'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && preg_match('/demo_?b\b|Démo B/iu', (string) file_get_contents($file->getPathname()))) {
                    $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                }
            }
        }
        $this->assertEqualsCanonicalizing(['app/Couriers/Companies/DemoB.php', 'config/couriers.php'], $found);
    }

    // The demo page

    public function test_the_demo_page_moves_parcels_of_both_companies(): void
    {
        $this->connect('demo_a', self::A);
        $this->post(route('demo.order'))->assertRedirect(route('demo'));
        $this->work();
        $order = Order::sole();
        $this->assertTrue($order->is_test);
        $this->get('/demonstration')->assertSee(__('demo.warning'))->assertSee($order->number)->assertSee(__('demo.confirm'));
        $this->post(route('demo.confirm', $order->id));
        $this->work();
        $demo = DemoParcel::sole();
        $this->get('/demonstration')->assertSee('Passer à «'."\u{a0}".'PICKED_UP');
        $this->post(route('demo.move', $demo->id), ['word' => 'DELIVERED'])->assertUnprocessable();

        Http::fake(['http://web/livreur/*' => Http::response(['received' => 1])]);
        $this->post(route('demo.move', $demo->id), ['word' => 'PICKED_UP'])->assertRedirect(route('demo'));
        $this->work();
        Http::assertSentCount(1);
        $sent = Http::recorded()[0][0];
        $this->withHeaders(['X-Demo-Time' => $sent->header('X-Demo-Time')[0], 'X-Demo-Signature' => $sent->header('X-Demo-Signature')[0]])
            ->call('POST', parse_url($sent->url(), PHP_URL_PATH), server: $this->transformHeadersToServerVars(['X-Demo-Time' => $sent->header('X-Demo-Time')[0], 'X-Demo-Signature' => $sent->header('X-Demo-Signature')[0]]), content: $sent->body())->assertOk();
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->get('/demonstration')->assertSee('PICKED_UP')->assertSee(__('couriers.status.picked_up'));

        // Moved twice before the worker had time: both are sent
        $this->post(route('demo.move', $demo->id), ['word' => 'IN_TRANSIT']);
        $this->post(route('demo.move', $demo->id), ['word' => 'OUT_FOR_DELIVERY']);
        $this->work();
        $this->assertSame(['PICKED_UP', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], Http::recorded()->map(fn ($pair) => $pair[0]['status'])->all());

        $this->connect('demo_b', self::B);
        $this->seller->update(['courier' => 'demo_b']);
        $this->confirmed('EL-2', ['isTest' => true]);
        CourierCity::sole()->update(['courier_city_id' => '102']);
        app(Engine::class)->resumeBlocked();
        $this->work();
        $b = DemoParcel::where('company', 'Livreur Démo B')->sole();
        $this->post(route('demo.move', $b->id), ['word' => 'Ramassé']);
        Http::assertSentCount(3);
        $this->schedule();
        $this->assertSame('Ramassé', Parcel::where('company', 'demo_b')->sole()->original_status);
    }

    public function test_the_demo_page_needs_a_login_never_answers_for_a_real_customer_and_can_be_off(): void
    {
        $order = app(OrderFlow::class)->receive(new IncomingOrder('EL-9', 'Client Essai', '+212600000000', 'Rabat', '1 rue de l’Exemple', '10', [], false), $this->store->id);
        $this->work();
        $this->post(route('demo.confirm', $order->id))->assertNotFound();

        auth()->logout();
        $this->get('/demonstration')->assertRedirect('/connexion');
        $this->actingAs($this->seller);
        config(['couriers.demo_page' => false]);
        $this->get('/demonstration')->assertNotFound();
        $this->post(route('demo.order'))->assertNotFound();
        $this->get('/reglages')->assertDontSee(__('pages.settings.demo'));
    }

    #[DataProvider('environments')]
    public function test_the_demo_page_is_off_by_default_in_production(?string $env, ?string $demo, bool $on): void
    {
        $before = [getenv('APP_ENV'), $_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null];
        $set = function (string $name, ?string $value) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($value === null ? $name : "$name=$value");
            if ($value !== null) {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        };
        try {
            $set('APP_ENV', $env);
            $set('DEMO_PAGE', $demo);
            $this->assertSame($on, (require base_path('config/couriers.php'))['demo_page']);
        } finally {
            $set('APP_ENV', $before[0] ?: 'testing');
            $set('DEMO_PAGE', null);
        }
    }

    public static function environments(): array
    {
        return [['production', null, false], [null, null, false], ['local', null, true], ['production', 'true', true], ['local', 'false', false]];
    }

    // Other sellers

    public function test_another_sellers_parcels_cities_rules_and_jobs_stay_out_of_reach(): void
    {
        $spy = SpyCourier::register();
        $connection = $this->connect('demo_a', self::A);
        $this->connect('spy');
        $order = $this->confirmed();
        $parcel = Parcel::sole();
        $demo = DemoParcel::sole();
        $rule = CityRule::create(['city_key' => 'fes', 'city' => 'Fès Secrète', 'company' => 'spy']);
        $city = CourierCity::create(['company' => 'demo_a', 'city_key' => 'x', 'city' => 'Ville Secrète']);
        $owner = $this->seller;

        $this->seller = $this->newSeller();
        $mine = $this->connect('demo_a', ['key' => 'cle-du-voisin']);
        foreach (['/', '/reglages', '/reglages/connexions', '/reglages/livreurs', '/reglages/villes', '/demonstration', '/configuration/2', '/reglages/livreurs/connecter', '/reglages/livreurs/connecter?livreur=demo_a', '/reglages/livreurs/connecter?livreur=spy'] as $address) {
            $this->get($address)->assertOk()->assertDontSee('Secrète')->assertDontSee($demo->tracking_number)->assertDontSee($connection->public_id)->assertDontSee('(1)');
        }
        $this->post(route('demo.move', $demo->id), ['word' => 'PICKED_UP'])->assertNotFound();
        $this->post(route('demo.confirm', $order->id))->assertNotFound();
        Livewire::test(CourierChoice::class)->call('removeCity', $rule->id)->assertNotFound();
        Livewire::test(CourierCities::class)->call('save', $city->id)->assertNotFound();
        foreach ([
            ...array_map(fn ($job) => fn () => app()->call([$job, 'handle']), [new AskParcel($this->seller->id, $parcel->id), new CancelParcel($this->seller->id, $parcel->id), new CheckCourier($this->seller->id, $connection->id, true), new SendDemoUpdate($this->seller->id, $demo->id, [])])] as $attempt) {
            try {
                $attempt();
                $this->fail('found');
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
        // Signed with their own key, about someone else's parcel
        $demo->forceFill(['word' => 'DELIVERED', 'moves' => 9]);
        $this->send($demo, 'cle-du-voisin', '/livreur/'.$mine->public_id.'/statuts')->assertNotFound();
        $this->send($demo, 'cle-du-voisin')->assertUnauthorized();

        $this->assertSame([0, 0, 0, 0], [Parcel::count(), CityRule::count(), CourierCity::count(), DemoParcel::count()]);
        app(Tenant::class)->run($owner->id, function () use ($order) {
            $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
            $this->assertSame([1, 1], [CityRule::count(), CourierCity::count()]);
        });
    }
}
