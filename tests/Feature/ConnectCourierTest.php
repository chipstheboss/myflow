<?php

namespace Tests\Feature;

use App\Automations\Engine;
use App\Automations\Templates;
use App\Couriers\Couriers;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Exceptions\WrongAccess;
use App\Jobs\AskParcel;
use App\Jobs\CancelParcel;
use App\Jobs\CheckCourier;
use App\Jobs\SendDemoUpdate;
use App\Livewire\ConnectCourier;
use App\Models\Alert;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\CourierRequest;
use App\Models\DemoParcel;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Services\ParcelTracker;
use App\Stores\IncomingOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Couriers\SpyCourier;
use Tests\TestCase;

/** Choosing, connecting, replacing and disconnecting a delivery company. Jobs run at once. */
class ConnectCourierTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'fausse-cle-pour-les-tests-WXYZ';

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        Http::preventStrayRequests();
        $this->seller = $this->newSeller();
    }

    private function newSeller(): Seller
    {
        $seller = Seller::factory()->create(['setup_step' => 5, 'shop_name' => 'Boutique Essai', 'setup_completed_at' => now()])->fresh();
        $this->actingAs($seller);

        return $seller;
    }

    private function open(string $company, bool $setup = false)
    {
        return Livewire::test(ConnectCourier::class, ['setup' => $setup])->call('choose', $company);
    }

    private function connect(string $company, array $access = ['key' => self::KEY]): Connection
    {
        $this->open($company)->set('access', $access)->call('check')->assertHasNoErrors();
        $this->actingAs($this->seller->fresh());

        return Connection::courier($company);
    }

    private function confirmed(string $number = 'EL-1'): Order
    {
        $store = Connection::firstOrCreate(['kind' => 'store', 'company' => 'custom_site'], ['credentials' => ['key' => 'x'], 'verified_at' => now()]);
        $order = app(OrderFlow::class)->receive(new IncomingOrder($number, 'Client Essai', '+212600000000', 'Rabat', '1 rue de l’Exemple', '199.00', [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']], false), $store->id);
        app(OrderFlow::class)->customerReplied($order, true);

        return $order->fresh();
    }

    // Choosing

    public function test_companies_are_searched_and_fields_appear_only_after_choosing(): void
    {
        SpyCourier::register('real', 'Société Réelle')->simulated = false;
        $page = Livewire::test(ConnectCourier::class)->assertSee('Livreur Démo A')->assertSee('Société Réelle')->assertDontSee('type="password"', false);
        // Simulated ones say so, real ones do not
        $this->assertSame(2, substr_count($page->html(), __('couriers.simulated')));
        $this->assertSame(1 + 2, substr_count($page->html(), __('couriers.real')));

        $page->set('search', 'reelle SOC')->assertSee('ne correspond à')->set('search', 'societe REEL')->assertSee('Société Réelle')->assertDontSee('Livreur Démo A');
        $page->set('search', '')->call('choose', 'demo_a')->assertSee('Clé Livreur Démo A')->assertDontSee('Numéro client')->assertSee(__('couriers.fields.key.simulated'));
        $page->call('backToList')->call('choose', 'demo_b')->assertSee('Numéro client')->assertSee(__('couriers.fields.customer_number.simulated'));
        $this->open('real')->assertSee(__('couriers.fields.key.help'));
        $this->open('inconnue')->assertNotFound();
        $this->get('/reglages/livreurs/connecter?livreur=inconnue')->assertOk()->assertSee(__('couriers.connect.search'));
    }

    public function test_every_listed_company_has_a_logo_and_one_that_is_not_ready_asks_for_no_key(): void
    {
        $page = Livewire::test(ConnectCourier::class);
        $names = app(Couriers::class)->real() + Couriers::soon();
        $this->assertCount(6, $names);
        foreach ($names as $code => $name) {
            $this->assertNotNull(Couriers::logo($code), $name);
            $page->assertSee($name)->assertSee(Couriers::logo($code));
        }
        $this->assertNull(Couriers::logo('../favicon'));

        foreach (Couriers::soon() as $code => $name) {
            $this->assertNotContains($code, Couriers::codes());
            Livewire::test(ConnectCourier::class)->call('choose', $code)->assertNotFound();
        }
        $page->call('askFor', 'forcelog')->assertSee(__('couriers.request.done', ['name' => 'Forcelog']))->call('askFor', 'forcelog');
        $this->assertSame(['Forcelog'], CourierRequest::pluck('name')->all());
        Livewire::test(ConnectCourier::class)->call('askFor', 'inconnue')->assertNotFound();
        $this->newSeller();
        $this->assertSame(0, CourierRequest::count());
    }

    public function test_a_missing_company_is_asked_once(): void
    {
        $page = Livewire::test(ConnectCourier::class, ['setup' => true])->set('search', 'Rapide Express')->call('askForAnother')->assertSet('wanted', 'Rapide Express');
        $page->set('wanted', '  ')->call('request')->assertHasErrors('wanted')->set('wanted', str_repeat('a', 61))->call('request')->assertHasErrors('wanted');
        $page->set('wanted', ' Rapide <b>Express</b> ')->call('request')->assertHasNoErrors()->assertSee('Votre demande pour Rapide <b>Express</b> est enregistrée')->assertSee(__('setup.skip'));
        $page->call('askForAnother')->set('wanted', 'RAPIDE <B>express</B>')->call('request');
        $this->assertSame(['Rapide <b>Express</b>'], CourierRequest::pluck('name')->all());

        $this->newSeller();
        $this->assertSame(0, CourierRequest::count());
        Livewire::test(ConnectCourier::class)->assertDontSee('Rapide')->call('askForAnother')->set('wanted', 'شركة')->call('request')->assertHasNoErrors();
        $this->artisan('couriers:requests')->expectsOutputToContain('شركة')->doesntExpectOutputToContain('@')->assertSuccessful();
    }

    // Access details

    public function test_access_details_are_encrypted_half_hidden_and_never_logged(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });
        foreach (['REFUS', 'PANNE', self::KEY] as $key) {
            $page = $this->open('demo_b')->set('access', ['key' => $key, 'customer_number' => '98765432'])->call('check');
        }
        $page->assertSet('access', ['public_key' => '', 'key' => '', 'customer_number' => '', 'pickup_city' => ''])->assertSee('••••WXYZ')->assertSee('••••32')->assertSee(__('connections.state_courier.connected'));
        foreach ([$page->html(), json_encode($page->snapshot), ...array_map(fn ($address) => $this->get($address)->getContent(), ['/', '/reglages', '/reglages/connexions', '/reglages/livreurs', '/reglages/livreurs/connecter?livreur=demo_b', '/configuration/3']),
            DB::table('connections')->value('credentials'), implode($logs), json_encode(Connection::sole())] as $text) {
            $this->assertStringNotContainsString(self::KEY, $text);
            $this->assertStringNotContainsString('98765432', $text);
        }
        $this->assertNotEmpty($logs);
        $this->assertSame(self::KEY, Connection::sole()->credentials['key']);
    }

    public function test_problems_say_how_to_fix_them_and_an_empty_field_keeps_the_old_value(): void
    {
        $page = $this->open('demo_b')->call('check')->assertHasErrors(['access.key', 'access.customer_number']);
        $page->set('access', ['key' => 'REFUS', 'customer_number' => '4210'])->call('check')->assertSee(__('connections.problem.rejected.1'))->assertSee(__('couriers.connect.keep'));
        $page->set('access.key', 'PANNE')->call('check')->assertHasNoErrors()->assertSee(__('connections.problem.unavailable.1'));
        $this->assertSame(['key' => 'PANNE', 'customer_number' => '4210'], Connection::sole()->credentials);
        // Connected: the form comes back only when asked
        $page->set('access.key', 'une-bonne-cle')->call('check')->assertDontSee('type="password"', false);
        $page->set('replacing', true)->assertSee('type="password"', false)->set('access.key', 'une-autre-cle')->call('check')->assertSee(__('connections.state_courier.connected'));
        $this->assertSame(['key' => 'une-autre-cle', 'customer_number' => '4210'], Connection::sole()->credentials);
    }

    public function test_an_answer_about_old_access_details_changes_nothing(): void
    {
        $spy = SpyCourier::register();
        $connection = $this->connect('spy');
        // The seller replaces the key while the company is answering about the first one.
        $old = Connection::courier('spy');
        $connection->update(['credentials' => ['key' => 'nouvelle'], 'verified_at' => null, 'check_started_at' => now()]);
        $this->assertFalse($old->succeeded(true));
        $this->assertNull($connection->fresh()->verified_at);
        $old = Connection::courier('spy');
        $old->disconnect();
        foreach (['succeeded', 'rejected'] as $answer) {
            $late = Connection::courier('spy')->setRawAttributes(['credentials' => 'ancienne valeur'] + Connection::courier('spy')->getAttributes(), true);
            $answer === 'succeeded' ? $late->succeeded() : $late->failed($answer);
            $this->assertSame('none', $connection->fresh()->state()->value);
        }
        // A check queued before asks nothing
        $spy->features[] = CourierFeature::Check;
        CheckCourier::dispatchSync($this->seller->id, $connection->id, true);
        $this->assertSame('none', $connection->fresh()->state()->value);
    }

    // In the guided setup

    public function test_the_setup_goes_on_alone_unless_there_is_something_to_copy(): void
    {
        $this->seller->update(['setup_step' => 3, 'setup_completed_at' => null]);
        $this->get('/configuration/3')->assertSee(__('setup.courier.heading'))->assertSee(__('couriers.request.open'))->assertSee(__('setup.skip'));
        $this->open('demo_a', true)->set('access.key', 'REFUS')->call('check')->assertNoRedirect()->set('access.key', self::KEY)->call('check')->assertRedirect(route('setup'));
        $this->assertSame(4, $this->seller->fresh()->setup_step);

        $spy = SpyCourier::register('real', 'Société Réelle');
        [$spy->simulated, $spy->features] = [false, [CourierFeature::Updates]];
        $page = $this->open('real', true)->set('access.key', self::KEY)->call('check')->assertNoRedirect();
        $page->assertSee(route('courier.news', Connection::courier('real')->public_id))->call('leave')->assertRedirect(route('setup'));
        // Nobody skips a step from the settings page
        Livewire::test(ConnectCourier::class)->call('leave')->assertNotFound();
    }

    public function test_a_check_that_never_ends_becomes_a_problem(): void
    {
        $this->connect('demo_a')->update(['verified_at' => null, 'check_started_at' => now()]);
        $page = $this->open('demo_a')->assertSee(__('setup.courier.checking'))->call('waitForCheck')->assertSee(__('setup.courier.checking'));
        $this->travel(2)->minutes();
        $page->call('waitForCheck')->assertSee(__('connections.problem.unavailable.1'));
    }

    // Settings

    public function test_the_settings_add_choose_and_list_companies(): void
    {
        $this->get('/reglages/connexions')->assertSee(__('connections.state_courier.none'))->assertDontSee('data-connection>', false)->assertSee(route('settings.connect'));
        $this->connect('demo_a');
        $this->connect('demo_b', ['key' => self::KEY, 'customer_number' => '4210']);
        $this->assertSame('demo_a', $this->seller->fresh()->courier);
        $this->get('/reglages/connexions')->assertSee('Livreur Démo A')->assertSee('Livreur Démo B')->assertSee('livreur=demo_b');
        $this->open('demo_a')->assertSee(__('couriers.connect.is_usual'));
        $this->open('demo_b')->call('makeUsual')->assertSee(__('couriers.connect.is_usual'));
        $this->assertSame('demo_b', $this->seller->fresh()->courier);
        Connection::courier('demo_a')->failed('rejected');
        $this->open('demo_a')->call('makeUsual')->assertNotFound();
    }

    public function test_disconnecting_keeps_the_history_and_connecting_again_follows_the_parcels(): void
    {
        $spy = SpyCourier::register();
        $connection = $this->connect('spy');
        $this->connect('demo_a');
        Templates::activate(Templates::for('confirm_ship'));
        $order = $this->confirmed();
        app(ParcelTracker::class)->apply(Parcel::sole()->id, new StatusNews('SPY-MF-'.$order->id, ParcelStatus::PickedUp, 'pris'));
        $before = [Parcel::sole()->toArray(), $order->fresh()->toArray(), $order->steps()->get()->toArray(), DB::table('parcel_updates')->get()->all()];

        $this->open('spy')->assertSee(__('couriers.disconnect.text_usual', ['name' => 'Livreur Espion']))->call('disconnect')->assertRedirect(route('settings.couriers'));
        $this->get('/reglages/livreurs')->assertSee(__('couriers.disconnect.choose'));
        $this->assertEquals($before, [Parcel::sole()->toArray(), $order->fresh()->toArray(), $order->steps()->get()->toArray(), DB::table('parcel_updates')->get()->all()]);
        $this->assertSame([[], 'none', null], [$connection->fresh()->credentials, $connection->fresh()->state()->value, $this->seller->fresh()->courier]);
        $this->actingAs($this->seller->fresh());
        $this->get("/suivi/{$order->id}")->assertOk()->assertSee('Livreur Espion')->assertSee('SPY-MF-'.$order->id)->assertSee(OrderStatus::Shipped->label());
        $this->get('/suivi?livreur=spy')->assertSee('EL-1');
        $this->get('/reglages/connexions')->assertDontSee(__('pages.settings.manage', ['name' => 'Livreur Espion']));

        // Nothing more is asked, and the next order waits instead of going to the other company.
        $this->travel(1)->days();
        $this->artisan('couriers:ask');
        AskParcel::dispatchSync($this->seller->id, Parcel::sole()->id);
        $this->assertSame(0, $spy->asked);
        $second = $this->confirmed('EL-2');
        $this->assertSame([OrderStatus::Confirmed, 0, 'blocked'], [$second->status, DemoParcel::count(), AutomationRun::latest('id')->first()->status->value]);
        $this->assertSame('problem:courier_missing', Alert::whereNull('done_at')->sole()->key);

        // Connected again: the same address, the old parcel is followed, the waiting order leaves.
        $address = $connection->public_id;
        $this->connect('spy');
        $this->assertSame([$address, 'spy'], [Connection::courier('spy')->public_id, $this->seller->fresh()->courier]);
        $spy->answer = fn ($number) => new StatusNews($number, ParcelStatus::Delivered, 'remis');
        $this->artisan('couriers:ask');
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        app(Engine::class)->resumeBlocked();
        $this->assertSame(OrderStatus::ParcelCreated, $second->fresh()->status);
    }

    public function test_disconnecting_another_company_keeps_the_usual_one(): void
    {
        $this->connect('demo_a');
        $this->connect('demo_b', ['key' => self::KEY, 'customer_number' => '4210']);
        $this->open('demo_b')->assertSee('Les commandes prévues pour Livreur Démo B attendront')->call('disconnect')->assertRedirect(route('settings.connections'));
        $this->get('/reglages/connexions')->assertSee('Livreur Démo B est déconnecté.')->assertSee(__('couriers.disconnect.kept'));
        $this->assertSame('demo_a', $this->seller->fresh()->courier);
    }

    public function test_a_disconnected_company_can_no_longer_send_news_or_receive_a_cancellation(): void
    {
        $connection = $this->connect('demo_a');
        Templates::activate(Templates::for('confirm_ship'));
        $order = $this->confirmed();
        $connection->fresh()->disconnect();
        // Signed with an empty key, which is what anybody could try
        $body = json_encode(['event' => 'e', 'parcel' => $order->tracking_number, 'reference' => "MF-{$order->id}", 'status' => 'DELIVERED', 'time' => now()->toIso8601String()]);
        $time = (string) now()->timestamp;
        $this->call('POST', route('courier.news', $connection->public_id, false), server: ['HTTP_X-Demo-Time' => $time, 'HTTP_X-Demo-Signature' => hash_hmac('sha256', "$time.$body", '')], content: $body)->assertNotFound();
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);

        SendDemoUpdate::dispatchSync($this->seller->id, DemoParcel::sole()->id, []);
        CancelParcel::dispatchSync($this->seller->id, Parcel::sole()->id);
        $this->assertSame('problem:parcel_after_cancel', Alert::whereNull('done_at')->sole()->key);
        $this->assertSame('created', Parcel::sole()->status);
    }

    public function test_a_key_refused_after_disconnecting_does_not_bring_the_problem_back(): void
    {
        $spy = SpyCourier::register();
        $this->connect('spy');
        Templates::activate(Templates::for('confirm_ship'));
        $spy->before = function () {
            Connection::courier('spy')->disconnect();
            throw new WrongAccess;
        };
        $order = $this->confirmed();
        $this->assertSame(['none', OrderStatus::Confirmed], [Connection::courier('spy')->state()->value, $order->fresh()->status]);
    }

    // Other sellers

    public function test_another_sellers_company_stays_out_of_reach(): void
    {
        $this->connect('demo_a');
        $page = $this->open('demo_a');
        $before = DB::table('connections')->get()->all();

        $this->seller = $this->newSeller();
        $this->get('/reglages/livreurs/connecter?livreur=demo_a')->assertOk()->assertDontSee('WXYZ')->assertDontSee(__('couriers.disconnect.open'));
        foreach (['disconnect', 'makeUsual'] as $action) {
            $this->open('demo_a')->call($action)->assertNotFound();
            // A page opened before changing account
            (clone $page)->call($action)->assertNotFound();
        }
        $this->connect('demo_a', ['key' => 'cle-du-voisin']);
        Connection::courier('demo_a')->disconnect();
        $this->assertEquals($before, DB::table('connections')->where('seller_id', $before[0]->seller_id)->get()->all());
    }
}
