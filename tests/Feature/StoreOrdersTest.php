<?php

namespace Tests\Feature;

use App\Automations\Templates;
use App\Couriers\Couriers;
use App\Enums\OrderStatus;
use App\Enums\StoreFeature;
use App\Exceptions\NoAnswer;
use App\Exceptions\WrongAccess;
use App\Jobs\ImportFile;
use App\Jobs\ImportRecentOrders;
use App\Jobs\PlaceTestOrder;
use App\Jobs\SendStatuses;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Models\StatusNotice;
use App\Models\StoreDelivery;
use App\Models\StoreImport;
use App\Models\StoreRequest;
use App\Reports\Figures;
use App\Services\OrderFlow;
use App\Services\OrderWriter;
use App\Services\StoreInbox;
use App\Services\StoreOutbox;
use App\Stores\IncomingOrder;
use App\Stores\OrderChange;
use App\Stores\StoreMessage;
use App\Stores\Stores;
use App\Support\Tenant;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Couriers\SpyCourier;
use Tests\Stores\SpyStore;
use Tests\TestCase;

/** What stores send, what they are told, and the orders the seller brings. */
class StoreOrdersTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private SpyStore $spy;

    private Connection $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        $this->spy = SpyStore::register();
        [$this->seller, $this->store] = $this->shop();
    }

    /** @return array{Seller, Connection} */
    private function shop(string $type = 'spy_store'): array
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'setup_completed_at' => now()])->fresh();
        $this->actingAs($seller);

        return [$seller, $this->connect($type)];
    }

    private function connect(string $type): Connection
    {
        return Connection::create(['kind' => 'store', 'company' => $type, 'name' => $type, 'credentials' => ['key' => 'fausse-cle'], 'verified_at' => now()])->fresh();
    }

    private function incoming(string $number = '1', array $with = []): IncomingOrder
    {
        return new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
            'total' => '100.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '100.00']], 'isTest' => false, ...$with,
        ]);
    }

    private function order(string $number = '1', array $with = [], bool $start = true): Order
    {
        return app(OrderFlow::class)->receive($this->incoming($number, $with), $this->store->id, start: $start)->fresh();
    }

    private function change(string $id, array $change, string $order = '1', string $at = 'now'): array
    {
        return app(StoreInbox::class)->take($this->store, StoreMessage::change($id, $order, new OrderChange(...$change), new DateTimeImmutable(now()->modify($at)->format(DATE_ATOM))));
    }

    private function parcel(Order $order): Parcel
    {
        return Parcel::create(['order_id' => $order->id, 'company' => 'demo_a', 'status' => 'created', 'reference' => "MF-$order->id", 'tracking_number' => 'SUIVI-1']);
    }

    // Received

    public function test_the_same_order_in_two_stores_is_two_orders_but_only_one_in_each(): void
    {
        $other = $this->connect('custom_site');
        foreach ([$this->store, $this->store, $other] as $i => $store) {
            [, $created] = app(StoreInbox::class)->take($store, StoreMessage::order("r$i", $this->incoming(), new DateTimeImmutable));
            $this->assertSame($i !== 1, $created);
        }
        $this->assertSame(2, Order::count());
    }

    public function test_a_change_before_its_order_waits_for_it(): void
    {
        [$order, $created] = $this->change('c2', ['city' => 'fes'], at: '+2 minutes');
        $this->assertSame([null, false], [$order, $created]);
        $this->change('c1', ['city' => 'Agadir', 'name' => 'Cliente Essai'], at: '+1 minute');
        $this->assertStringNotContainsString('Agadir', (string) DB::table('store_deliveries')->orderByDesc('id')->value('waiting'), 'kept encrypted');

        [$order] = app(StoreInbox::class)->take($this->store, StoreMessage::order('o', $this->incoming(), new DateTimeImmutable));
        $this->assertSame(['Cliente Essai', 'Fès'], [$order->customer_name, $order->city]);
        $this->assertSame(0, StoreDelivery::whereNotNull('waiting')->count());
    }

    public function test_an_older_or_repeated_change_does_nothing(): void
    {
        $order = $this->order();
        $this->change('new', ['address' => '2 avenue Nouvelle'], at: '+2 minutes');
        $this->change('old', ['address' => '3 avenue Ancienne'], at: '+1 minute');
        $this->change('new', ['address' => '4 avenue Répétée'], at: '+3 minutes');
        $this->assertSame('2 avenue Nouvelle', $order->fresh()->address);
        $this->assertSame(1, $order->steps()->where('type', 'changed_by_store')->count());
    }

    public function test_a_change_after_the_parcel_only_warns_the_seller(): void
    {
        foreach (['store_change_late' => ['city' => 'Agadir'], 'store_cancel_late' => ['status' => OrderStatus::Cancelled]] as $problem => $change) {
            $order = $this->order($problem);
            $this->parcel($order);
            $this->change($problem, $change, $problem);
            $this->assertSame([OrderStatus::Received, 'Rabat'], [$order->fresh()->status, $order->fresh()->city]);
            $this->assertSame(__("alerts.$problem", ['number' => $problem]), Alert::where('order_id', $order->id)->sole()->text);
            $this->get('/')->assertSee(__('todo.groups.store'))->assertSee(__("alerts.$problem", ['number' => $problem]));
        }
    }

    public function test_an_order_cancelled_in_the_store_stops_and_the_store_is_not_told_again(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $order = $this->order();
        $this->assertSame(OrderStatus::AwaitingReply, $order->status);
        $this->change('c', ['status' => OrderStatus::Cancelled]);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(0, StatusNotice::count());
        $this->get("/suivi/$order->id")->assertSee(__('orders.step.cancelled_by_store'));
        // A second one, and a confirmation too late
        $this->change('c-again', ['status' => OrderStatus::Cancelled]);
        app(OrderFlow::class)->customerReplied($order, true);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_an_unclear_change_never_replaces_something_clear(): void
    {
        $order = $this->order();
        $this->change('c', ['phone' => '12', 'city' => 'Quelque part']);
        $this->assertSame(['+212600000000', 'Rabat', false], [$order->fresh()->customer_phone, $order->fresh()->city, $order->fresh()->city_unclear]);
    }

    public function test_an_unclear_city_and_phone_wait_for_the_store_or_the_seller(): void
    {
        $order = $this->order(with: ['customerPhone' => 'demain', 'city' => 'Quelque part']);
        $this->get('/')->assertSee(__('todo.groups.contact'))->assertSee(__('alerts.links.phone_unclear'))->assertSee(__('alerts.links.city_unclear'));
        $this->change('c', ['phone' => '0600000001']);
        $this->get('/')->assertDontSee(__('alerts.links.phone_unclear'))->assertSee(__('alerts.links.city_unclear'));
        app(OrderFlow::class)->correct($order, 'Client Essai', '0600000001', 'Quelque part', '1 rue de l’Exemple');
        $this->assertSame([false, 'Quelque part'], [$order->fresh()->city_unclear, $order->fresh()->city]);
        $this->get('/')->assertSee(__('todo.nothing'));
    }

    // Told

    public function test_the_store_is_told_each_decision_once_and_in_order(): void
    {
        $order = $this->order();
        $this->assertSame([], $this->spy->told, 'nothing to say yet');
        app(OrderFlow::class)->confirm($order);
        app(OrderFlow::class)->parcelCreated($order->fresh(), $this->parcel($order), 'Livreur Démo A', true);
        $this->assertSame([['confirmed', null, null], ['parcel_created', 'SUIVI-1', 'Livreur Démo A']], array_map(fn ($one) => [$one->status->value, $one->trackingNumber, $one->company], $this->spy->told));
        // The same job again finds nothing left.
        (new SendStatuses($this->seller->id, $order->id))->handle(app(Tenant::class), app(Stores::class), app(Couriers::class));
        $this->assertCount(2, $this->spy->told);
        $this->assertSame(['sent'], StatusNotice::distinct()->pluck('state')->all());
    }

    public function test_two_jobs_at_the_same_time_send_a_status_once(): void
    {
        $order = $this->order();
        $this->spy->before = function () use ($order) {
            $this->spy->before = null;
            SendStatuses::dispatch($this->seller->id, $order->id);
        };
        app(OrderFlow::class)->confirm($order);
        $this->assertCount(1, $this->spy->told);
    }

    public function test_a_silent_store_is_asked_again_for_a_day_with_the_same_id(): void
    {
        Queue::fake([SendStatuses::class]);
        $order = $this->order();
        app(OrderFlow::class)->confirm($order);
        $this->spy->before = fn () => throw new NoAnswer;
        $try = fn () => app()->call([new SendStatuses($this->seller->id, $order->id), 'handle']);
        $hours = 0;
        for ($i = 1; $i <= 8; $i++) {
            $try();
            $this->assertCount($i, $this->spy->told);
            // Too early: nothing leaves.
            $try();
            $this->assertCount($i, $this->spy->told);
            $this->assertSame($i >= 5 ? 'status_silent' : null, $this->store->fresh()->send_problem);
            $minutes = config('stores.send_again_after')[$i - 1] ?? 0;
            $hours += $minutes / 60;
            $this->travel($minutes)->minutes();
        }
        $this->assertEqualsWithDelta(24, $hours, 1);
        $this->assertSame(['failed', 1], [StatusNotice::sole()->state, count(array_unique(array_map(fn ($one) => $one->id, $this->spy->told)))]);
        $this->get('/')->assertSee(__('connections.problem.status_silent.0', ['name' => 'spy_store']));

        // It works again, and the seller saves the address: what failed leaves too.
        $this->spy->before = null;
        app(StoreOutbox::class)->sendAgain($this->store->fresh());
        $try();
        $this->assertSame(['sent', null], [StatusNotice::sole()->state, $this->store->fresh()->send_problem]);
    }

    public function test_a_refusal_tells_the_seller_at_once_and_orders_still_arrive(): void
    {
        $this->spy->before = fn () => throw new WrongAccess;
        $order = $this->order();
        app(OrderFlow::class)->confirm($order);
        $this->assertSame('status_refused', $this->store->fresh()->send_problem);
        $this->get('/')->assertSee(__('connections.problem.status_refused.0', ['name' => 'spy_store']));
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->order('2');
        $this->assertSame(2, Order::count());
    }

    public function test_our_own_status_coming_back_changes_nothing(): void
    {
        $order = $this->order();
        app(OrderFlow::class)->cancel($order);
        $steps = $order->steps()->count();
        $this->change('echo', ['status' => OrderStatus::Cancelled, 'cause' => $this->spy->told[0]->id, 'city' => 'Agadir']);
        $this->assertSame([$steps, 'Rabat'], [$order->steps()->count(), $order->fresh()->city]);
    }

    public function test_a_test_order_never_reaches_a_real_store(): void
    {
        $order = $this->order(with: ['isTest' => true]);
        app(OrderFlow::class)->confirm($order);
        $trial = app(OrderFlow::class)->startTest($this->incoming('T', ['isTest' => true]), Templates::for('confirm_only')->version);
        app(OrderFlow::class)->customerReplied($trial, true);
        $this->assertSame([0, []], [StatusNotice::count(), $this->spy->told]);
    }

    public function test_a_store_without_tracking_or_disconnected_is_not_told(): void
    {
        $this->spy->features = [StoreFeature::Receive, StoreFeature::SendStatus];
        $order = $this->order();
        app(OrderFlow::class)->confirm($order);
        app(OrderFlow::class)->parcelCreated($order->fresh(), $this->parcel($order), 'Livreur Démo A', true);
        $this->assertSame(['confirmed'], array_map(fn ($one) => $one->status->value, $this->spy->told));

        Queue::fake([SendStatuses::class]);
        app(OrderWriter::class)->change($order->fresh(), OrderStatus::Shipped);
        $this->store->disconnect();
        app()->call([new SendStatuses($this->seller->id, $order->id), 'handle']);
        $this->assertSame([1, 1], [count($this->spy->told), StatusNotice::where('state', 'dropped')->count()]);
    }

    public function test_the_next_minute_finds_what_a_lost_job_left(): void
    {
        Queue::fake();
        $order = $this->order();
        app(OrderFlow::class)->confirm($order);
        Queue::fake();
        $import = StoreImport::create(['connection_id' => $this->store->id, 'start' => false, 'total' => 0, 'rows' => []]);
        $this->artisan('stores:send');
        Queue::assertNothingPushed();
        $this->travel(4)->minutes();
        $this->artisan('stores:send');
        $this->artisan('stores:send');
        Queue::assertPushed(SendStatuses::class, fn ($job) => [$job->sellerId, $job->orderId] === [$this->seller->id, $order->id]);
        Queue::assertPushed(ImportFile::class, 1);
        Queue::assertPushed(ImportFile::class, fn ($job) => $job->importId === $import->id);
    }

    public function test_old_requests_are_forgotten_but_the_order_is_still_recognised(): void
    {
        $send = fn () => app(StoreInbox::class)->take($this->store, StoreMessage::order('o', $this->incoming(), new DateTimeImmutable));
        $send();
        $this->travel(31)->days();
        $this->artisan('stores:send', ['--clean' => true]);
        $this->assertSame(0, StoreDelivery::count());
        $this->assertFalse($send()[1]);
        $this->assertSame(1, Order::count());
    }

    // Brought by the seller

    public function test_recent_orders_are_added_once_and_left_alone_until_the_seller_decides(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->spy->orders = [$this->incoming('A', ['date' => new DateTimeImmutable('2027-01-02 09:00:00 UTC')]), $this->incoming('B')];
        ImportRecentOrders::dispatch($this->seller->id, $this->store->id, false);
        ImportRecentOrders::dispatch($this->seller->id, $this->store->id, true);
        $this->assertSame([2, 0], [Order::count(), Message::count()], 'asked again, the same orders stay as they are');
        $old = Order::where('number', 'A')->sole();
        $this->assertSame(['2027-01-02', OrderStatus::Received], [$old->created_at->format('Y-m-d'), $old->status]);

        $this->assertTrue(app(OrderFlow::class)->automate($old));
        $this->assertFalse(app(OrderFlow::class)->automate($old), 'pressed twice');
        $this->assertSame([OrderStatus::AwaitingReply, 1], [$old->fresh()->status, Message::count()]);
    }

    public function test_a_store_that_does_not_give_its_orders_says_so_without_details(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });
        $this->spy->before = fn () => throw new NoAnswer('+212600000000');
        ImportRecentOrders::dispatch($this->seller->id, $this->store->id, false);
        $this->assertSame('no_import', $this->store->fresh()->problem);
        $this->assertStringNotContainsString('+212600000000', implode($logs));
        $this->get('/')->assertSee(__('connections.problem.no_import.0', ['name' => 'spy_store']));
    }

    private function import(array $orders, bool $start = false): StoreImport
    {
        return StoreImport::create(['connection_id' => $this->store->id, 'start' => $start, 'total' => count($orders), 'rows' => array_map(fn ($order) => $order->toArray(), $orders)]);
    }

    public function test_a_file_is_added_once_even_if_its_job_runs_twice_or_was_cut(): void
    {
        $rows = [$this->incoming('A'), $this->incoming('B', ['date' => new DateTimeImmutable('2027-01-05')]), $this->incoming('C')];
        $import = $this->import($rows);
        $this->assertStringNotContainsString('Client Essai', DB::table('store_imports')->value('rows'));
        // The first line was saved, then the worker stopped before writing it down.
        app(OrderFlow::class)->receive($rows[0], $this->store->id, imported: true, start: false);
        ImportFile::dispatch($this->seller->id, $import->id);
        ImportFile::dispatch($this->seller->id, $import->id);
        $import->refresh();
        $this->assertSame([3, 3, 2, 0, null], [Order::count(), $import->done, $import->added, $import->failed, $import->rows]);
        $this->assertNotNull($import->finished_at);
        $this->assertSame([false], Order::distinct()->pluck('automated')->all());
    }

    public function test_one_impossible_line_does_not_stop_the_file(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $import = $this->import([$this->incoming('A', ['currency' => 'TROP LONG']), $this->incoming('B')], start: true);
        ImportFile::dispatch($this->seller->id, $import->id);
        $this->assertSame([2, 1, 1], [$import->refresh()->done, $import->added, $import->failed]);
        $this->assertSame(OrderStatus::AwaitingReply, Order::sole()->status);
    }

    public function test_the_false_shop_goes_through_the_same_door_and_only_makes_test_orders(): void
    {
        $this->store = $this->connect('demo_store');
        PlaceTestOrder::dispatch($this->seller->id, $this->store->id);
        PlaceTestOrder::dispatch($this->seller->id, Connection::where('company', 'spy_store')->sole()->id);
        $this->assertSame([$this->store->id, true], [Order::sole()->connection_id, Order::sole()->is_test]);
        $this->assertSame([true, true], [$this->store->fresh()->simulated, $this->store->fresh()->verified_at !== null]);
        ImportRecentOrders::dispatch($this->seller->id, $this->store->id, false);
        $this->assertSame(4, Order::where('is_test', true)->count());
        app(OrderFlow::class)->confirm(Order::oldest('id')->first());
        $this->assertSame('sent', StatusNotice::sole()->state);
    }

    // Money

    public function test_a_paid_order_asks_the_customer_for_nothing_and_another_currency_makes_no_parcel(): void
    {
        $courier = SpyCourier::register();
        Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'x'], 'cities' => $courier->cities([])])->succeeded(true);
        $this->seller->update(['courier' => 'spy']);
        Templates::activate(Templates::for('confirm_ship'));
        foreach (['cash' => [], 'paid' => ['payment' => 'paid'], 'euro' => ['currency' => 'EUR']] as $number => $with) {
            app(OrderFlow::class)->customerReplied($this->order($number, $with), true);
        }
        $this->assertSame(['100.00', '0.00'], array_map(fn ($request) => (string) $request->total, $courier->requests));
        $this->assertSame(__('alerts.other_currency', ['number' => 'euro']), Alert::whereNull('done_at')->sole()->text);

        foreach (Order::whereIn('number', ['cash', 'paid'])->get() as $order) {
            app(OrderWriter::class)->change($order, OrderStatus::Shipped);
            app(OrderWriter::class)->change($order, OrderStatus::Delivered);
        }
        $this->assertSame([1, '100.00'], [Figures::cash()->orders, Figures::cash()->total]);
        $paid = Order::where('number', 'paid')->sole();
        $this->assertFalse(app(OrderFlow::class)->markPaid($paid, true));
        $this->get("/suivi/$paid->id")->assertSee(__('order.already_paid'))->assertDontSee(__('tracking.mark_paid'));
        $this->get('/suivi/'.Order::where('number', 'euro')->sole()->id)->assertSee("100,00\u{a0}EUR");
        $this->get('/suivi?argent=a-recevoir')->assertSee('cash')->assertDontSee('/suivi/'.$paid->id);
    }

    // Automations for some stores

    public function test_an_automation_follows_only_its_stores(): void
    {
        $second = $this->connect('custom_site');
        $first = Automation::create(['template' => 'a']);
        $definition = Templates::for('confirm_only')->definition()->data();
        $first->publish($definition + ['stores' => [$second->id]]);
        $first->update(['active' => true, 'activated_at' => now()]);
        $this->assertSame(OrderStatus::Received, $this->order()->status);
        $order = app(OrderFlow::class)->receive($this->incoming('2'), $second->id);
        $this->assertSame(OrderStatus::AwaitingReply, $order->fresh()->status);

        // One for the other store can be active beside it.
        $other = Automation::create(['template' => 'b']);
        $other->publish($definition + ['stores' => [$this->store->id]]);
        Templates::activate($other);
        $this->assertSame(2, Automation::where('active', true)->count());
    }

    // Other sellers

    public function test_no_job_or_message_reaches_another_seller(): void
    {
        $order = $this->order();
        $import = $this->import([$this->incoming('X')]);
        [$other] = $this->shop();
        $jobs = [
            new ImportFile($other->id, $import->id),
            new ImportRecentOrders($other->id, $this->store->id, true),
            new PlaceTestOrder($other->id, $this->store->id),
        ];
        foreach ($jobs as $job) {
            try {
                app()->call([$job, 'handle']);
                $this->fail($job::class);
            } catch (ModelNotFoundException) {
            }
        }
        $this->actingAs($this->seller);
        Queue::fake();
        app(OrderFlow::class)->confirm($order);
        app()->call([new SendStatuses($other->id, $order->id), 'handle']);
        $this->assertSame([[], 'waiting'], [$this->spy->told, DB::table('status_notices')->value('state')]);
        // The same number and the same request in another shop is another order.
        $this->actingAs($other);
        $theirs = Connection::sole();
        [$new] = app(StoreInbox::class)->take($theirs, StoreMessage::order('o', $this->incoming(), new DateTimeImmutable));
        $this->assertNotSame($order->id, $new->id);
        foreach ([StatusNotice::class, StoreImport::class, StoreRequest::class] as $model) {
            $this->assertSame(0, $model::count(), $model);
        }
    }

    public function test_the_requested_platforms_are_counted_without_names_of_sellers(): void
    {
        StoreRequest::create(['name' => 'Plateforme X', 'name_key' => 'plateformex']);
        $this->shop();
        StoreRequest::create(['name' => 'plateforme x', 'name_key' => 'plateformex']);
        $this->artisan('stores:requests')->expectsTable(['Platform', 'Sellers', 'Last request'], [['Plateforme X', 2, '2027-01-11']])->assertSuccessful();
    }
}
