<?php

namespace Tests\Feature;

use App\Automations\Engine;
use App\Automations\Templates;
use App\Couriers\CreatedParcel;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\OrderStage;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use App\Jobs\AdvanceRun;
use App\Livewire\OrderPage;
use App\Livewire\Orders;
use App\Messaging\SimulatedMessenger;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Reports\Journey;
use App\Reports\RunStory;
use App\Services\OrderFlow;
use App\Services\OrderWriter;
use App\Services\ParcelTracker;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Database\Seeders\FakeOrders;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Couriers\SpyCourier;
use Tests\TestCase;

/** The list of orders and the page of one order. Jobs run at once. */
class TrackingTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Connection $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        Http::preventStrayRequests();
        $this->seller = $this->newSeller();
        $this->store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x'], 'verified_at' => now()]);
    }

    private function newSeller(): Seller
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'setup_completed_at' => now()])->fresh();
        $this->actingAs($seller);

        return $seller;
    }

    private function order(string $number = 'EL-1', array $with = []): Order
    {
        return app(OrderFlow::class)->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
            'total' => '199.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']], 'isTest' => false, ...$with,
        ]), $this->store->id)->fresh();
    }

    /** @param list<string> $path */
    private function moved(Order $order, string ...$path): Order
    {
        foreach ($path as $status) {
            $this->assertTrue(app(OrderWriter::class)->change($order, OrderStatus::from($status)), $status);
        }

        return $order->fresh();
    }

    private function shipWithSpy(array $features = [CourierFeature::Status, CourierFeature::Find]): SpyCourier
    {
        $spy = SpyCourier::register();
        $spy->features = $features;
        Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'k'], 'verified_at' => now()]);
        $this->seller->update(['courier' => 'spy']);
        $this->actingAs($this->seller->fresh());
        Templates::activate(Templates::for('confirm_ship'));

        return $spy;
    }

    /** The company never answered. */
    private function uncertain(SpyCourier $spy): Order
    {
        $spy->before = fn () => throw new NoAnswer;
        $order = $this->order();
        app(OrderFlow::class)->customerReplied($order, true);
        $spy->before = null;
        $this->assertSame('uncertain', Parcel::sole()->status);

        return $order->fresh();
    }

    private function page(Order $order)
    {
        return Livewire::test(OrderPage::class, ['order' => $order->id]);
    }

    private function numbers(array $filters): array
    {
        $page = Livewire::withQueryParams($filters)->test(Orders::class);

        return $page->viewData('orders')->pluck('number')->sort()->values()->all();
    }

    // The journey

    public static function journeys(): array
    {
        $road = ['confirmed', 'parcel_created', 'shipped', 'out_for_delivery'];

        return [
            'new' => [[], 'received:current confirmed:next shipped:next out_for_delivery:next delivered:next'],
            'no answer' => [['awaiting_reply', 'to_call'], 'received:current confirmed:next shipped:next out_for_delivery:next delivered:next'],
            'parcel ready' => [['confirmed', 'parcel_created'], 'received:done confirmed:current shipped:next out_for_delivery:next delivered:next'],
            'on its way' => [$road, 'received:done confirmed:done shipped:done out_for_delivery:current delivered:next'],
            'delivered' => [[...$road, 'delivered'], 'received:done confirmed:done shipped:done out_for_delivery:done delivered:done'],
            'a company that skips steps' => [['confirmed', 'parcel_created', 'delivered'], 'received:done confirmed:done shipped:done out_for_delivery:done delivered:done'],
            'cancelled at once' => [['cancelled'], 'received:done cancelled:ended'],
            'cancelled later' => [['confirmed', 'cancelled'], 'received:done confirmed:done cancelled:ended'],
            'failed' => [[...$road, 'refused'], 'received:done confirmed:done shipped:done out_for_delivery:done refused:problem'],
            'tried again' => [[...$road, 'refused', 'out_for_delivery'], 'received:done confirmed:done shipped:done out_for_delivery:current delivered:next'],
            'returned' => [[...$road, 'delivered', 'returned'], 'received:done confirmed:done shipped:done out_for_delivery:done delivered:done returned:ended'],
        ];
    }

    #[DataProvider('journeys')]
    public function test_the_journey_has_five_stops_and_three_other_endings(array $path, string $expected): void
    {
        $order = $this->moved($this->order(), ...$path);
        $stops = (new Journey($order))->stops();
        $this->assertSame($expected, implode(' ', array_map(fn ($stop) => "{$stop['key']}:{$stop['state']}", $stops)));
        // Always a word and an icon, in the list and on the page
        $html = $this->blade('<x-journey.line :order="$order" />', ['order' => $order]);
        foreach ((new Journey($order))->shortStops() as $stop) {
            $html->assertSee($stop['title'])->assertSee('('.__("ui.journey.{$stop['state']}").')');
        }
        $this->assertLessThanOrEqual(5, substr_count((string) $html, '<svg'));
        $this->page($order)->assertOk()->assertSee(end($stops)['title']);
    }

    public function test_the_journey_is_the_same_for_every_company(): void
    {
        SpyCourier::register('one', 'Livreur Un');
        SpyCourier::register('two', 'Livreur Deux');
        $seen = [];
        foreach (['one' => ['PRIS', 'CHEZ LE CLIENT', 'OK'], 'two' => ['collected', 'on the road', 'done']] as $company => $words) {
            $order = $this->moved($this->order($company), 'confirmed');
            $parcel = Parcel::create(['order_id' => $order->id, 'company' => $company, 'status' => 'creating', 'reference' => $company]);
            app(ParcelTracker::class)->created($parcel, "T-$company", null);
            app(OrderFlow::class)->parcelCreated($order, $parcel, $company, true);
            foreach ([ParcelStatus::PickedUp, ParcelStatus::OutForDelivery, ParcelStatus::Delivered] as $i => $status) {
                app(ParcelTracker::class)->apply($parcel->id, new StatusNews("T-$company", $status, $words[$i]));
            }
            $seen[] = (string) $this->blade('<x-journey.line :order="$order" />', ['order' => $order->fresh()]);
        }
        $this->assertSame($seen[0], $seen[1]);
        $this->assertStringContainsString('Livrée', $seen[0]);
    }

    public function test_the_page_shows_the_dates_in_morocco_and_what_the_company_did_not_say(): void
    {
        $order = $this->moved($this->order(), 'confirmed', 'parcel_created', 'delivered');
        // The clock of Morocco, whatever its offset is that day
        $time = now()->toImmutable()->setTimezone('Africa/Casablanca')->format('H:i');
        $this->page($order)->assertSee("11 janv. à $time")->assertSee(__('order.not_said'));
    }

    public function test_the_date_given_by_the_company_is_kept(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->order();
        app(OrderFlow::class)->customerReplied($order, true);
        $this->travel(2)->days();
        $at = now()->subDay();
        app(ParcelTracker::class)->apply(Parcel::sole()->id, new StatusNews('SPY-MF-'.$order->id, ParcelStatus::Delivered, 'OK', $at->toDateTimeImmutable()));
        $this->assertTrue($order->fresh()->delivered_at->equalTo($at));
        $this->assertSame(0, $spy->asked);
    }

    // The list

    public function test_an_order_is_found_by_name_phone_number_or_tracking_number(): void
    {
        $this->order('EL-100', ['customerName' => 'Hélène Benali', 'customerPhone' => '+212612345678']);
        $order = $this->order('EL-200', ['customerName' => 'محمد الفاسي', 'customerPhone' => '0655443322']);
        $order->update(['tracking_number' => 'DA-XY99ZZ']);

        foreach (['helene', 'BENALI hel', 'Hélène Benali', '06 12 34 56 78', '0612345678', '+212 612-345-678', '00212612345678', '3456', 'el-100', 'EL100', '#100'] as $text) {
            $this->assertSame(['EL-100'], $this->numbers(['q' => $text]), $text);
        }
        foreach (['محمد', '+212655443322', 'da-xy99', 'xy99zz'] as $text) {
            $this->assertSame(['EL-200'], $this->numbers(['q' => $text]), $text);
        }
        foreach (['%', '_', "' OR 1=1 --", 'inconnu', '0699999999'] as $text) {
            $this->assertSame([], $this->numbers(['q' => $text]), $text);
        }
        $this->assertCount(2, $this->numbers(['q' => '  ']));
        Livewire::withQueryParams(['q' => 'inconnu'])->test(Orders::class)->assertSee(__('tracking.none_title'))->call('clear')->assertSee('EL-100');
    }

    public function test_the_filters(): void
    {
        $this->shipWithSpy();
        $fes = $this->order('EL-1', ['city' => 'Fès']);
        $this->order('EL-2', ['city' => 'FES ']);
        $rabat = $this->order('EL-3');
        app(OrderFlow::class)->customerReplied($fes, true);
        app(OrderFlow::class)->customerReplied($rabat, false);
        // 23:30 on the 10th in UTC is already the 11th in Morocco, or still the 10th: ask PHP.
        $edge = $this->order('EL-4');
        Order::whereKey($edge->id)->update(['created_at' => '2027-01-05 23:30:00']);
        $day = Order::find($edge->id)->created_at->setTimezone('Africa/Casablanca')->format('Y-m-d');

        $this->assertSame(['EL-1', 'EL-2'], $this->numbers(['ville' => 'fes']));
        $this->assertSame(['EL-3'], $this->numbers(['statut' => 'cancelled']));
        $this->assertSame(['EL-1'], $this->numbers(['livreur' => 'spy']));
        $this->assertSame(['EL-4'], $this->numbers(['du' => $day, 'au' => $day]));
        $this->assertSame(['EL-1', 'EL-2', 'EL-3'], $this->numbers(['du' => '2027-01-11']));
        $this->assertSame([], $this->numbers(['au' => '2027-01-04']));
        $this->assertSame([], $this->numbers(['ville' => 'fes', 'statut' => 'cancelled']));
        // Anything unreadable in the address never breaks the page
        $this->assertSame([], $this->numbers(['statut' => 'x']));
        $this->assertCount(4, $this->numbers(['du' => '2027-02-31', 'au' => 'demain']));
        $this->get('/suivi?q[]=a&page=zzz')->assertOk();
    }

    public function test_every_status_is_in_one_stage_and_the_board_shows_them(): void
    {
        $statuses = array_merge(...array_map(fn ($stage) => $stage->statuses(), OrderStage::cases()));
        $this->assertEqualsCanonicalizing(OrderStatus::cases(), $statuses);
        foreach (OrderStage::cases() as $stage) {
            $this->assertNotSame('', $stage->label());
        }

        FakeOrders::create($this->seller, 100);
        $all = Order::all();
        $page = Livewire::withQueryParams(['vue' => 'etapes'])->test(Orders::class);
        foreach (OrderStage::cases() as $stage) {
            $here = $all->whereIn('status', $stage->statuses());
            $this->assertSame($here->count(), $page->viewData('counts')[$stage->value]);
            $shown = $page->viewData('board')[$stage->value];
            $this->assertCount(min(Orders::PER_STAGE, $here->count()), $shown);
            $this->assertTrue($shown->every(fn ($order) => in_array($order->status, $stage->statuses(), true)));
            $this->assertCount(min(100, $here->count()), collect(Livewire::withQueryParams(['etape' => $stage->value])->test(Orders::class)->viewData('orders')->total() === $here->count() ? $here : []));
        }
        // The other filters count too, and something unreadable in the address never breaks the page
        $page->set('ville', 'rabat');
        $this->assertSame($all->where('city_key', 'rabat')->count(), array_sum($page->viewData('counts')));
        $this->get('/suivi?etape=x')->assertOk()->assertSee(__('tracking.none_title'));
        $this->get('/suivi?vue=x&etape[]=a')->assertOk();
    }

    public function test_the_list_shows_when_something_last_happened(): void
    {
        $order = $this->order('EL-1');
        $this->travel(3)->days();
        $this->get('/suivi')->assertSee('il y a 3');
        $order->steps()->create(['type' => 'customer_wrote', 'source' => 'customer']);
        $this->get('/suivi')->assertSee(__('tracking.now'))->assertDontSee('il y a 3');
    }

    public function test_pages_of_twenty_and_money_received_from_the_list(): void
    {
        FakeOrders::create($this->seller, 45);
        $page = Livewire::test(Orders::class)->assertSee(__('ui.pages.here', ['page' => 1, 'last' => 3]))->call('nextPage')->call('nextPage');
        $this->assertCount(5, $page->viewData('orders'));
        // A new search starts at the first page
        $page->set('q', 'amina')->assertViewHas('orders', fn ($orders) => $orders->currentPage() === 1 && $orders->total() === 6);

        $page = Livewire::withQueryParams(['argent' => 'a-recevoir'])->test(Orders::class);
        $due = $page->viewData('orders')->total();
        $first = $page->viewData('orders')->first();
        $page->call('paid', $first->id)->assertSee(__('tracking.paid', ['number' => $first->number]));
        $this->assertSame($due - 1, $page->viewData('orders')->total());
        $this->assertNotNull($first->fresh()->paid_at);
    }

    // Actions

    public function test_the_seller_confirms_and_the_automation_ships(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->order();
        Alert::create(['order_id' => $order->id, 'key' => 'text:x', 'text' => 'Appelez-le']);
        $page = $this->page($order)->assertSee(__('order.confirm'))->call('confirm')->assertSee(__('order.news.confirmed'))->assertDontSee(__('order.confirm').'<', false);
        $this->assertSame([OrderStatus::ParcelCreated, ["MF-{$order->id}"], 0], [$order->fresh()->status, $spy->made, Alert::whereNull('done_at')->count()]);
        // Pressed twice, or on an old page
        $page->call('confirm')->assertSee(__('order.news.moved'))->call('cancel')->assertSee(__('order.news.moved'));
        $this->assertCount(1, $spy->made);
        $this->assertSame(1, $order->steps()->where('type', 'confirmed_by_seller')->count());
    }

    public function test_confirming_starts_the_automations_that_wait_for_a_yes(): void
    {
        Templates::activate(tap(Templates::for('confirm_only'))->publish([
            'start' => ['event' => 'customer_confirmed'], 'conditions' => [], 'steps' => [['do' => 'send_message', 'text' => 'Merci']],
        ])->automation ?? Automation::sole());
        $order = $this->order();
        $this->page($order)->call('confirm');
        $this->assertSame(['Merci'], Message::pluck('text')->all());
    }

    public function test_the_seller_cancels_and_everything_stops(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->order();
        $this->page($order)->call('cancel')->assertSee(__('order.news.cancelled'))->assertDontSee('data-open="cancel-order"', false);
        $this->assertSame([OrderStatus::Cancelled, 'stopped', []], [$order->fresh()->status, AutomationRun::sole()->status->value, $spy->made]);
    }

    public function test_the_call_button_uses_the_customers_phone(): void
    {
        $this->page($this->order('EL-1', ['customerPhone' => '+212 600-000000']))->assertSeeHtml('href="tel:+212600000000"');
    }

    public function test_money_is_received_once_and_only_for_a_delivered_order(): void
    {
        $order = $this->moved($this->order(), 'confirmed', 'parcel_created');
        $this->page($order)->call('pay', true)->assertSee(__('order.news.moved'));
        $this->assertNull($order->fresh()->paid_at);
        $order = $this->moved($order, 'delivered');
        $page = $this->page($order)->call('pay', true)->assertSee(__('tracking.received'))->call('pay', true);
        $this->assertSame(1, $order->steps()->where('type', 'paid')->count());
        $page->call('pay', false)->assertSee(__('tracking.to_receive'));
        $this->assertNull($order->fresh()->paid_at);
    }

    /** Otherwise the seller would look at an old page while the worker is doing the next step. */
    public function test_the_page_looks_again_soon_while_something_is_happening(): void
    {
        $this->shipWithSpy();
        $quiet = $this->order();
        $this->page($quiet)->assertSeeHtml('wire:poll.20s');
        Queue::fake();
        $this->page($this->order('EL-2'))->assertSeeHtml('wire:poll.2s');
        $this->page($quiet)->call('confirm')->assertSeeHtml('wire:poll.2s');
    }

    // Trying again

    public function test_a_parcel_that_exists_is_found_and_never_created_again(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->uncertain($spy);
        $spy->has = fn () => new CreatedParcel('DEJA-1', 'en route');
        $this->page($order)->assertSee(__('order.check.automatic', ['company' => 'Livreur Espion']))
            ->call('retry', AutomationRun::sole()->id, false)->assertSee(__('story.results.found', ['company' => 'Livreur Espion']))->assertSee('DEJA-1');
        $this->assertSame([[], ["MF-{$order->id}"], 'created', 'DEJA-1'], [$spy->made, $spy->looked, Parcel::sole()->status, $order->fresh()->tracking_number]);
        $this->assertSame([OrderStatus::ParcelCreated, 'done', 0], [$order->fresh()->status, AutomationRun::sole()->status->value, Alert::whereNull('done_at')->count()]);
        // Its next news is not mistaken for something already known
        $this->assertTrue(app(ParcelTracker::class)->apply(Parcel::sole()->id, new StatusNews('DEJA-1', ParcelStatus::InTransit, 'en route')));
    }

    public function test_a_parcel_that_does_not_exist_is_created_once(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->uncertain($spy);
        $run = AutomationRun::sole()->id;
        $page = $this->page($order)->call('retry', $run, false)->assertSee(__('story.results.not_found', ['company' => 'Livreur Espion']));
        $page->call('retry', $run, false)->assertSee(__('order.news.moved'));
        app(Engine::class)->advance($run);
        $this->assertSame([["MF-{$order->id}"], ["MF-{$order->id}"], 1], [$spy->made, $spy->looked, Parcel::count()]);
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
    }

    public function test_without_a_clear_answer_about_the_parcel_nothing_is_created(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->uncertain($spy);
        $run = AutomationRun::sole()->id;
        Alert::query()->update(['done_at' => now()]);
        $spy->has = fn () => throw new NoAnswer;
        $this->page($order)->call('retry', $run, false);
        $this->assertSame([[], 'uncertain', 'stopped', 1], [$spy->made, Parcel::sole()->status, AutomationRun::sole()->status->value, Alert::whereNull('done_at')->count()]);

        // A refused key: it waits, and looks again before creating once the key is corrected.
        $spy->has = fn () => throw new WrongAccess;
        $this->page($order)->call('retry', $run, false);
        $this->assertSame([[], 'checking', 'blocked'], [$spy->made, Parcel::sole()->status, AutomationRun::sole()->status->value]);
        $spy->has = fn () => new CreatedParcel('DEJA-1');
        Connection::courier('spy')->succeeded();
        app(Engine::class)->resumeBlocked();
        $this->assertSame([[], 'created', 3], [$spy->made, Parcel::sole()->status, count($spy->looked)]);
    }

    public function test_news_or_a_cancellation_during_the_check(): void
    {
        $spy = $this->shipWithSpy();
        $order = $this->uncertain($spy);
        // The company speaks about the parcel while we are asking, then answers that it has none.
        $spy->has = function () {
            app(ParcelTracker::class)->apply(Parcel::sole()->id, new StatusNews('DEJA-1', ParcelStatus::PickedUp, 'pris'));

            return null;
        };
        $this->page($order)->call('retry', AutomationRun::sole()->id, false);
        $this->assertSame([[], 'created', OrderStatus::Shipped], [$spy->made, Parcel::sole()->status, $order->fresh()->status]);
    }

    public function test_an_order_cancelled_before_the_check_still_warns_about_the_parcel(): void
    {
        $order = $this->uncertain($this->shipWithSpy());
        Queue::fake();
        $this->page($order)->call('retry', AutomationRun::sole()->id, false);
        $this->assertSame(['checking', 0], [Parcel::sole()->status, Alert::whereNull('done_at')->count()]);
        $this->page($order)->call('cancel');
        $this->assertSame(['uncertain', 'problem:parcel_uncertain'], [Parcel::sole()->status, Alert::whereNull('done_at')->sole()->key]);
    }

    public function test_when_the_company_cannot_be_asked_the_seller_must_look_first(): void
    {
        $spy = $this->shipWithSpy([CourierFeature::Status]);
        $order = $this->uncertain($spy);
        $run = AutomationRun::sole()->id;
        $page = $this->page($order)->assertSee(__('order.check.title', ['company' => 'Livreur Espion']))->assertSee("MF-{$order->id}");
        $page->call('retry', $run, false)->assertSee(__('order.news.moved'));
        $this->assertSame([], $spy->made);
        $page->call('retry', $run, true)->assertSee(__('order.news.retried'));
        $this->assertSame([["MF-{$order->id}"], [], OrderStatus::ParcelCreated], [$spy->made, $spy->looked, $order->fresh()->status]);
    }

    public function test_the_seller_gives_the_number_of_the_parcel_they_found(): void
    {
        $spy = $this->shipWithSpy([CourierFeature::Status]);
        $order = $this->uncertain($spy);
        $page = $this->page($order)->call('found')->assertHasErrors('tracking')->set('tracking', 'a b')->call('found')->assertSee(__('order.check.format'));
        $page->set('tracking', ' ABC-1234 ')->call('found')->assertHasNoErrors()->assertSee(__('order.news.found'))->assertSee('ABC-1234');
        $this->assertSame([[], 'ABC-1234', OrderStatus::ParcelCreated], [$spy->made, $order->fresh()->tracking_number, $order->fresh()->status]);
        $this->assertSame(0, Alert::whereNull('done_at')->count());
        $page->set('tracking', 'ABC-9999')->call('found');
        $this->assertSame('ABC-1234', Parcel::sole()->tracking_number);
    }

    public function test_a_refused_parcel_and_a_failed_step_are_tried_again(): void
    {
        $spy = $this->shipWithSpy();
        $spy->before = fn () => throw new ParcelRefused;
        $order = $this->order();
        app(OrderFlow::class)->customerReplied($order, true);
        $run = AutomationRun::sole();
        $this->page($order)->call('retry', $run->id, false);
        // Refused again: the seller hears about it again.
        $this->assertSame(['refused', 1, 0], [$run->fresh()->reason, Alert::whereNull('done_at')->count(), Parcel::count()]);

        $spy->before = function () {
            throw new NotDelivered('down');
        };
        Queue::fake();
        $this->page($order)->call('retry', $run->id, false);
        try {
            app(Engine::class)->advance($run->id);
        } catch (NotDelivered) {
        }
        (new AdvanceRun($this->seller->id, $run->id))->failed();
        $this->assertSame(['failed', 'problem:parcel_failed'], [$run->fresh()->status->value, Alert::whereNull('done_at')->sole()->key]);
        $this->page($order)->assertSee(__('story.now.failed'))->call('retry', $run->id, false);
        $spy->before = null;
        app(Engine::class)->advance($run->id);
        $this->assertSame([["MF-{$order->id}"], 'done'], [$spy->made, $run->fresh()->status->value]);
        $this->assertSame(0, Alert::whereNull('done_at')->count());
    }

    public function test_a_message_that_perhaps_arrived_is_never_offered_again(): void
    {
        $messenger = new class extends SimulatedMessenger
        {
            public int $calls = 0;

            public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string
            {
                $this->calls++;
                throw new NoAnswer;
            }
        };
        $this->app->instance(SimulatedMessenger::class, $messenger);
        Templates::activate(Templates::for('confirm_only'));
        $order = $this->order();
        $this->page($order)->assertSee(__('story.results.uncertain'))->assertSee(__('order.message.uncertain'))->assertDontSee(__('order.retry').'<', false)
            ->call('retry', AutomationRun::sole()->id, true)->assertSee(__('order.news.moved'));
        $this->assertSame(1, $messenger->calls);
    }

    public function test_each_action_is_explained_in_french(): void
    {
        $this->shipWithSpy();
        $order = $this->order();
        $this->page($order)->assertSee('Confirmer puis expédier')->assertSee('Message envoyé.')->assertSee(__('story.now.awaiting_answer'));
        app(OrderFlow::class)->customerReplied($order, true);
        $this->page($order)->assertSee(__('story.done.create_parcel', ['company' => 'Livreur Espion']))->assertSee(__('story.now.done'));

        // Every word the engine can write has its own sentence.
        $engine = (string) file_get_contents(app_path('Automations/Engine.php'));
        preg_match_all("/(?:note|stepDone)\\((?:\\\$run, )?'(\\w+)'/", $engine, $results);
        foreach (array_diff(array_unique($results[1]), ['done', 'waits_skipped', 'wait_skipped']) as $result) {
            $this->assertTrue(Lang::has("story.results.$result"), $result);
        }
        preg_match_all("/this->stop\\(\\\$run, '(\\w+)'/", $engine, $reasons);
        foreach ([...$reasons[1], 'cancelled', 'answered', 'outdated', 'not_confirmed', 'address_incomplete'] as $reason) {
            $this->assertTrue(Lang::has("story.stopped.$reason"), $reason);
        }
        // A deleted automation keeps its name in the history.
        Automation::sole()->remove();
        $this->assertSame('Confirmer puis expédier', (new RunStory($order, AutomationRun::sole()))->title());
    }

    // Other sellers

    public function test_another_sellers_orders_stay_out_of_reach(): void
    {
        $spy = $this->shipWithSpy([CourierFeature::Status]);
        $order = $this->uncertain($spy);
        $alert = Alert::sole();
        $delivered = $this->moved($this->order('EL-9', ['customerName' => 'Voisin Secret', 'city' => 'Ville Secrète']), 'confirmed', 'parcel_created', 'delivered');
        $run = AutomationRun::first();
        $page = $this->page($order);
        $before = [$order->fresh()->toArray(), $delivered->fresh()->toArray(), $run->fresh()->toArray(), Parcel::sole()->toArray(), $alert->fresh()->toArray()];

        $this->newSeller();
        Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'y'], 'verified_at' => now()]);
        $mine = app(OrderFlow::class)->receive(new IncomingOrder('MOI-1', 'Mon Client', '+212600000001', 'Safi', '2 rue de l’Exemple', '10.00', [['name' => 'Sac', 'quantity' => 1, 'unit_price' => '10.00']], false), Connection::sole()->id);
        $this->get("/suivi/{$order->id}")->assertNotFound();
        foreach (['', '?q=secret', '?ville=villesecrete', '?livreur=spy', '?argent=a-recevoir'] as $query) {
            $this->get("/suivi$query")->assertOk()->assertDontSee('EL-9')->assertDontSee('Voisin Secret')->assertDontSee('Ville Secrète')->assertDontSee('Livreur Espion');
        }

        $refused = function (callable $act): void {
            try {
                $act()->assertNotFound();
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        };
        $refused(fn () => Livewire::test(Orders::class)->call('paid', $delivered->id));
        // The run and the alert of someone else, from the page of my own order
        $refused(fn () => $this->page($mine)->call('retry', $run->id, true));
        $refused(fn () => $this->page($mine)->call('done', $alert->id));
        // A page opened by the first seller, used with the session of the second
        foreach ([['confirm'], ['cancel'], ['pay', true], ['retry', $run->id, true], ['found'], ['done', $alert->id]] as $call) {
            $refused(fn () => (clone $page)->set('tracking', 'VOL-1234')->call(...$call));
        }

        $this->actingAs($this->seller->fresh());
        $this->assertSame($before, [$order->fresh()->toArray(), $delivered->fresh()->toArray(), $run->fresh()->toArray(), Parcel::sole()->toArray(), $alert->fresh()->toArray()]);
        $this->assertSame([], $spy->made);
    }

    public function test_fake_orders_of_the_test_mode_have_no_page_here(): void
    {
        $automation = Templates::for('confirm_only');
        $trial = app(OrderFlow::class)->startTest(new IncomingOrder('ESSAI-1', 'Cliente Essai', '+212600000000', 'Rabat', '1 rue de l’Exemple', '10.00', [], true), $automation->versionToTest());
        $this->get("/suivi/{$trial->id}")->assertNotFound();
        $this->get('/suivi')->assertDontSee('ESSAI-1');
        $this->assertNull(app(Tenant::class)->run($this->seller->id, fn () => Order::fromStore()->first()));
    }
}
