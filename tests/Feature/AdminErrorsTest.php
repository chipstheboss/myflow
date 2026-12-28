<?php

namespace Tests\Feature;

use App\Automations\Engine;
use App\Automations\Templates;
use App\Couriers\CreatedParcel;
use App\Enums\CourierFeature;
use App\Enums\IncidentType;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\RunStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use App\Jobs\AdvanceRun;
use App\Jobs\AskParcel;
use App\Jobs\CheckCourier;
use App\Livewire\Admin\Client;
use App\Livewire\Admin\Clients;
use App\Livewire\Admin\Errors;
use App\Messaging\SimulatedMessenger;
use App\Models\Admin;
use App\Models\AdminAction;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Incident;
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Models\StatusNotice;
use App\Services\IncidentRetry;
use App\Services\OrderFlow;
use App\Services\OrderWriter;
use App\Stores\FakeOrder;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Closure;
use Database\Seeders\FakeOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Couriers\SpyCourier;
use Tests\Stores\SpyStore;
use Tests\TestCase;

/** The admin's two pages: one client, and what goes wrong everywhere. Jobs run at once, and nothing is ever really sent. */
class AdminErrorsTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Connection $store;

    private object $messenger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        Http::preventStrayRequests();
        $this->messenger = new class extends SimulatedMessenger
        {
            public array $sent = [];

            public ?Closure $before = null;

            public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string
            {
                $this->before && ($this->before)();
                $this->sent[] = $text;

                return null;
            }
        };
        $this->app->instance(SimulatedMessenger::class, $this->messenger);
        $this->seller = $this->shop('Boutique Atlas');
        $this->store = $this->as($this->seller, fn () => Connection::create(['kind' => 'store', 'company' => 'custom_site', 'name' => 'Site Atlas', 'credentials' => ['key' => 'cle-secrete-atlas'], 'verified_at' => now()]));
        // Only the admin is logged in: nothing here may depend on a seller's login.
        $this->actingAs(Admin::create(['email' => 'admin@example.com', 'password' => 'mot-de-passe-admin'])->fresh(), 'admin');
        Auth::shouldUse('web');
    }

    private function shop(string $name, array $with = []): Seller
    {
        return Seller::factory()->create(['shop_name' => $name, 'setup_completed_at' => now(), ...$with])->fresh();
    }

    private function as(Seller $seller, Closure $work): mixed
    {
        return app(Tenant::class)->run($seller->id, $work);
    }

    private function turnOn(string $template): void
    {
        $this->as($this->seller, fn () => Templates::activate(Templates::for($template)));
    }

    private function order(string $number = 'EL-1', array $with = []): Order
    {
        return $this->as($this->seller, fn () => app(OrderFlow::class)->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Cliente Secrète', 'customerPhone' => '+212611223344', 'city' => 'Rabat', 'address' => '7 impasse Confidentielle',
            'total' => '199.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']], 'isTest' => false, ...$with,
        ]), $this->store->id));
    }

    private function failing(Closure $work): void
    {
        try {
            $work();
        } catch (NotDelivered) {
            // Without a real queue, the job's error comes back here, after its last try.
        }
    }

    private function failedMessage(string $number = 'EL-1'): Incident
    {
        $this->turnOn('confirm_only');
        $this->messenger->before = fn () => throw new NotDelivered;
        $this->failing(fn () => $this->order($number));
        $this->messenger->before = null;

        return $this->last();
    }

    private function last(): Incident
    {
        return Incident::withoutGlobalScope('seller')->latest('id')->firstOrFail();
    }

    private function courier(array $features = [CourierFeature::Status]): SpyCourier
    {
        $spy = SpyCourier::register();
        $spy->features = $features;
        $this->as($this->seller, fn () => Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'cle-livreur'], 'verified_at' => now()]));
        $this->seller->update(['courier' => 'spy']);

        return $spy;
    }

    private function confirm(Order $order): void
    {
        $this->as($this->seller, fn () => app(OrderFlow::class)->confirm($order));
    }

    // Who may come in

    public function test_a_seller_cannot_open_the_pages_nor_call_their_actions(): void
    {
        $incident = $this->failedMessage();
        // Pages opened before losing the right
        $open = [
            [Livewire::test(Errors::class)->assertOk(), 'retry', $incident->id],
            [Livewire::test(Errors::class), 'resolve', $incident->id],
            [Livewire::test(Client::class, ['client' => $this->seller->id])->assertOk(), 'retry', $incident->id],
            [Livewire::test(Client::class, ['client' => $this->seller->id]), 'block', $this->seller->id],
            [Livewire::test(Clients::class), 'block', $this->seller->id],
        ];

        Auth::guard('admin')->logout();
        $this->actingAs($this->seller, 'web');
        foreach ($open as [$page, $action, $id]) {
            $page->call($action, $id)->assertForbidden();
        }
        foreach (['/administration', '/administration/erreurs', "/administration/clients/{$this->seller->id}"] as $address) {
            $this->get($address)->assertForbidden();
        }
        foreach ([Clients::class => [], Errors::class => [], Client::class => ['client' => $this->seller->id]] as $class => $with) {
            Livewire::test($class, $with)->assertForbidden();
        }

        $this->assertSame([], $this->messenger->sent);
        $this->assertNull($incident->fresh()->resolved_at);
        $this->assertNull($this->seller->fresh()->blocked_at);
        $this->assertSame(0, AdminAction::count());

        Auth::guard('web')->logout();
        $this->get('/administration/erreurs')->assertRedirect('/administration/connexion');
    }

    public function test_the_address_uses_the_number_of_the_client(): void
    {
        $this->get('/administration')->assertSee(route('admin.client', $this->seller->id));
        $this->get('/administration/clients/999999')->assertNotFound();
        $this->get('/administration/clients/'.$this->seller->email)->assertNotFound();
    }

    // One client

    public function test_a_shop_without_anything_is_shown_without_invented_values(): void
    {
        $new = Seller::factory()->create()->fresh();

        $this->get("/administration/clients/{$new->id}")->assertOk()->assertSee(__('admin.clients.no_shop'))->assertSee(__('admin.unknown'))
            ->assertSee(__('admin.status.setup'))->assertSee(__('admin.client.no_orders'))->assertSee(__('admin.client.no_messages'))
            ->assertSee(__('admin.client.no_order_yet'))->assertSee(__('figures.nothing'))->assertSee(__('admin.errors.none'))->assertSee(__('admin.client.states.none'));
    }

    public function test_the_page_shows_the_activity_and_hides_what_is_private(): void
    {
        $this->turnOn('confirm_only');
        for ($i = 1; $i <= 5; $i++) {
            $order = $this->order("EL-$i");
        }
        $this->confirm($order);
        $this->as($this->seller, fn () => app(OrderFlow::class)->receive(FakeOrder::make(), $this->store->id));
        $other = $this->shop('Boutique Rif');
        FakeOrders::create($other, 3);
        $text = $this->messenger->sent[0];

        $page = Livewire::test(Client::class, ['client' => $this->seller->id])->assertOk()->assertSee('Cliente Secrète')->assertSee('Rabat')->assertSee('199,00')->assertSee('Site Atlas');
        $activity = $page->viewData('activity');
        $this->assertSame([5, 5, 1, 20, 0], [$activity->today, $activity->week, $activity->confirmed, $activity->rate, $activity->failed]);
        $this->assertCount(6, $page->viewData('orders'), 'the fake one is listed, never counted');
        foreach (['+212611223344', '7 impasse Confidentielle', 'cle-secrete-atlas', e($text), 'FAUX-'] as $private) {
            $page->assertDontSee($private, false);
        }
        $this->assertSame(['sent', null], [$page->viewData('messages')[0]['status'], $page->viewData('messages')[0]['reason']]);
    }

    public function test_only_the_twenty_most_recent_are_listed(): void
    {
        FakeOrders::create($this->seller, 25);
        $orders = Livewire::test(Client::class, ['client' => $this->seller->id])->viewData('orders');
        $this->assertCount(20, $orders);
        $this->assertSame($orders->sortByDesc('created_at')->pluck('id')->all(), $orders->pluck('id')->all());
    }

    public function test_the_status_says_where_a_client_is_stuck(): void
    {
        $status = fn (Seller $seller) => Livewire::test(Client::class, ['client' => $seller->id])->viewData('status')->label();
        $new = fn (int $step) => Seller::factory()->create(['setup_step' => $step])->fresh();
        $this->assertSame(__('admin.status.active'), $status($this->seller));
        $this->assertSame(__('admin.status.setup'), $status($new(2)));

        $store = $new(2);
        $this->as($store, fn () => Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x'], 'problem' => 'bad_key']));
        $this->assertSame('Bloqué à l’étape 2 : la clé collée dans la boutique n’est pas la bonne', $status($store));

        $courier = $new(3);
        $this->as($courier, fn () => Connection::create(['kind' => 'courier', 'company' => 'demo_a', 'credentials' => ['key' => 'x'], 'problem' => 'rejected']));
        $this->assertSame('Bloqué à l’étape 3 : le livreur refuse la clé', $status($courier));

        $last = $new(5);
        $this->as($last, fn () => Templates::for('confirm_ship')->update(['chosen_at' => now()]));
        $this->assertSame('Bloqué à l’étape 5 : aucun livreur n’est connecté', $status($last));

        // It skipped the setup, but it works.
        $works = $new(1);
        $this->as($works, function () {
            Templates::activate(Templates::for('confirm_only'));
            $store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x']]);
            app(OrderFlow::class)->receive(FakeOrder::make(), $store->id);
        });
        $this->assertSame(__('admin.status.setup'), $status($works), 'a fake order proves nothing');
        FakeOrders::create($works, 1);
        $this->assertSame(__('admin.status.active'), $status($works));

        $works->forceFill(['blocked_at' => now()])->save();
        $this->assertSame(__('admin.status.blocked'), $status($works));
        $this->get('/administration')->assertSee('Bloqué à l’étape 2')->assertSee(__('admin.status.blocked'));
    }

    public function test_the_list_of_clients_does_not_ask_more_for_more_clients(): void
    {
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            Livewire::test(Clients::class)->assertOk();

            return count(DB::getQueryLog());
        };
        $before = $count();
        Seller::factory()->count(10)->create();
        $this->assertSame($before, $count());
    }

    public function test_blocking_from_the_detail_page_is_recorded_once(): void
    {
        $page = Livewire::test(Client::class, ['client' => $this->seller->id]);
        $page->call('block', $this->seller->id)->assertSee(__('admin.status.blocked'));
        $page->call('block', $this->seller->id);
        $page->call('unblock', $this->seller->id)->assertSee(__('admin.status.active'));

        $this->assertSame(['block', 'unblock'], AdminAction::orderBy('id')->pluck('action')->all());
        $this->assertSame([Admin::sole()->id, $this->seller->id], [AdminAction::first()->admin_id, AdminAction::first()->seller_id]);
        $this->assertNotNull(AdminAction::first()->created_at);
    }

    // A message, sent once

    public function test_pressed_twice_a_message_leaves_once(): void
    {
        $incident = $this->failedMessage();
        $this->assertSame([IncidentType::Message, 'unavailable', 1, false], [$incident->type, $incident->reason, $incident->attempts, $incident->is_test]);
        $this->assertSame([], $this->messenger->sent);

        $one = Livewire::test(Errors::class)->assertSee(__('admin.errors.retry'));
        $two = Livewire::test(Errors::class);
        $one->call('retry', $incident->id)->assertSee(__('admin.errors.news.retried'))->assertSee(__('admin.errors.none'));
        $two->call('retry', $incident->id)->assertSee(__('admin.errors.news.already_resolved'));

        $this->assertCount(1, $this->messenger->sent);
        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertSame(['retry'], AdminAction::pluck('action')->all());
        $this->assertSame([$this->seller->id, $incident->id], [AdminAction::sole()->seller_id, AdminAction::sole()->incident_id]);
    }

    public function test_while_a_try_is_running_the_button_is_off_and_the_server_refuses(): void
    {
        $incident = $this->failedMessage();
        Queue::fake();
        $page = Livewire::test(Errors::class)->call('retry', $incident->id)->assertSee(__('admin.errors.retrying'))->assertSee(__('admin.errors.state.busy'));
        $this->assertSame('busy', $page->viewData('choices')[$incident->id]);
        $page->call('retry', $incident->id)->assertSee(__('admin.errors.news.busy'));
        Queue::assertPushed(AdvanceRun::class, 1);
    }

    public function test_a_try_that_fails_again_adds_to_the_same_line(): void
    {
        $incident = $this->failedMessage();
        $this->messenger->before = fn () => throw new NotDelivered;
        $this->failing(fn () => app(IncidentRetry::class)->retry($incident->id));

        $this->assertSame([1, 2, null], [Incident::withoutGlobalScope('seller')->count(), $incident->fresh()->attempts, $incident->fresh()->resolved_at]);
        $this->assertSame('retry', Livewire::test(Errors::class)->viewData('choices')[$incident->id]);
    }

    public function test_nothing_is_sent_for_an_order_cancelled_or_delivered_since(): void
    {
        $cancelled = $this->failedMessage('EL-1');
        $delivered = $this->failedMessage('EL-2');
        $order = fn (Incident $of) => Order::withoutGlobalScope('seller')->findOrFail($of->order_id);

        $this->as($this->seller, fn () => app(OrderFlow::class)->cancel($order($cancelled)));
        $this->assertNotNull($cancelled->fresh()->resolved_at, 'there is nothing left to send');
        // Even if its line were still open
        $cancelled->fresh()->forceFill(['resolved_at' => null])->save();
        DB::table('automation_runs')->where('order_id', $cancelled->order_id)->update(['status' => 'failed']);

        $this->as($this->seller, function () use ($order, $delivered) {
            $one = $order($delivered);
            foreach ([OrderStatus::Confirmed, OrderStatus::ParcelCreated, OrderStatus::Shipped, OrderStatus::Delivered] as $status) {
                $this->assertTrue(app(OrderWriter::class)->change($one, $status));
            }
        });

        $page = Livewire::test(Errors::class);
        $this->assertSame(['none', 'none'], array_values($page->viewData('choices')));
        $page->call('retry', $cancelled->id)->assertSee(__('admin.errors.news.cancelled'));
        $page->call('retry', $delivered->id)->assertSee(__('admin.errors.news.delivered'));
        $this->assertSame([[], 0], [$this->messenger->sent, AdminAction::count()]);
    }

    public function test_a_thank_you_after_the_delivery_can_still_be_sent(): void
    {
        $order = $this->order();
        $this->as($this->seller, function () use ($order) {
            foreach ([OrderStatus::Confirmed, OrderStatus::ParcelCreated, OrderStatus::Shipped, OrderStatus::Delivered] as $status) {
                app(OrderWriter::class)->change($order, $status);
            }
            Templates::activate(Templates::for('out_for_delivery'));
        });
        $definition = ['start' => ['event' => 'delivered'], 'conditions' => [], 'steps' => [['do' => 'send_message', 'text' => 'Merci']]];
        $this->as($this->seller, fn () => Templates::for('thanks')->publish($definition));
        $this->turnOn('thanks');
        $this->messenger->before = fn () => throw new NotDelivered;
        $this->failing(fn () => $this->as($this->seller, fn () => app(Engine::class)->emit($order, OrderEventType::Delivered)));
        $this->messenger->before = null;

        $this->assertSame('retried', app(IncidentRetry::class)->retry($this->last()->id));
        $this->assertSame(['Merci'], $this->messenger->sent);
    }

    public function test_a_message_that_perhaps_arrived_is_never_sent_again(): void
    {
        $this->turnOn('confirm_only');
        $this->messenger->before = fn () => throw new NoAnswer;
        $this->order();
        $this->messenger->before = null;
        $incident = $this->last();
        $this->assertSame('uncertain', $incident->reason);

        $page = Livewire::test(Errors::class)->assertDontSee(__('admin.errors.retry').'<', false);
        $page->call('retry', $incident->id)->assertSee(__('admin.errors.news.maybe_sent'));
        $this->assertSame([], $this->messenger->sent);
        $page->call('resolve', $incident->id)->assertSee(__('admin.errors.none'));
        $page->call('resolve', $incident->id)->assertSee(__('admin.errors.news.already_resolved'));
        $this->assertSame([Admin::sole()->id, ['resolve']], [$incident->fresh()->resolved_by, AdminAction::pluck('action')->all()]);
        $detail = Livewire::test(Client::class, ['client' => $this->seller->id]);
        $this->assertSame([1, 1], [$detail->viewData('activity')->failed, $detail->viewData('activity')->uncertain]);
        $this->assertSame($incident->words()[0], $detail->viewData('messages')[0]['reason']);
    }

    public function test_a_wrong_phone_is_for_the_shop_to_correct(): void
    {
        $this->turnOn('confirm_only');
        $order = $this->order(with: ['customerPhone' => '12']);
        $incident = $this->last();
        $this->assertSame(['phone_unclear', 0], [$incident->reason, $incident->attempts]);
        $this->assertSame('impossible', app(IncidentRetry::class)->retry($incident->id));

        $this->as($this->seller, fn () => app(OrderFlow::class)->correct($order, 'Client Essai', '0600000000', 'Rabat', '1 rue de l’Exemple'));
        $this->assertCount(1, $this->messenger->sent);
        $this->assertNotNull($incident->fresh()->resolved_at);
    }

    public function test_the_test_mode_writes_no_error(): void
    {
        $this->messenger->before = fn () => throw new NotDelivered;
        $this->failing(fn () => $this->as($this->seller, fn () => app(OrderFlow::class)->startTest(FakeOrder::make(), tap(Templates::for('confirm_only'))->refresh()->version)));
        $this->assertSame(0, Incident::withoutGlobalScope('seller')->count());
        $this->assertSame(1, AutomationRun::withoutGlobalScope('seller')->where('status', RunStatus::Failed)->count());
    }

    // Parcels

    public function test_a_refused_parcel_is_tried_again_once(): void
    {
        $spy = $this->courier();
        $this->turnOn('confirm_ship');
        $spy->before = fn () => throw new ParcelRefused;
        $this->confirm($this->order());
        $spy->before = null;
        $incident = $this->last();
        $this->assertSame([IncidentType::Parcel, 'refused', 1], [$incident->type, $incident->reason, $incident->attempts]);

        $retry = app(IncidentRetry::class);
        $this->assertSame(['retried', 'already_resolved'], [$retry->retry($incident->id), $retry->retry($incident->id)]);
        $this->assertCount(1, $spy->made);
    }

    public function test_a_parcel_that_may_exist_is_looked_for_or_left_alone(): void
    {
        $spy = $this->courier([CourierFeature::Status]);
        $this->turnOn('confirm_ship');
        $spy->before = fn () => throw new NoAnswer;
        $this->confirm($this->order());
        $spy->before = null;
        $incident = $this->last();
        $this->assertSame('uncertain', $incident->reason);
        $this->assertSame('impossible', app(IncidentRetry::class)->retry($incident->id), 'nobody can look but the shop');
        $this->assertSame([], $spy->made);

        $spy->features[] = CourierFeature::Find;
        $spy->has = fn ($reference) => new CreatedParcel('DEJA-1', null);
        $this->assertSame('retried', app(IncidentRetry::class)->retry($incident->id));
        $this->assertSame([[], 1], [$spy->made, count($spy->looked)]);
        $this->assertNotNull($incident->fresh()->resolved_at);
    }

    public function test_a_parcel_that_waits_for_the_shop_is_listed(): void
    {
        $this->turnOn('confirm_ship');
        $this->confirm($this->order());
        $this->assertSame([IncidentType::Parcel, 'courier_missing', 0], [$this->last()->type, $this->last()->reason, $this->last()->attempts]);
        $this->assertSame('none', Livewire::test(Errors::class)->viewData('choices')[$this->last()->id]);
    }

    // Connections, orders and delivery news

    public function test_a_lost_connection_is_checked_again_and_closes_alone(): void
    {
        $this->courier();
        $fail = fn () => $this->as($this->seller, fn () => Connection::courier('spy')->failed('unavailable'));
        $fail();
        $fail();
        $incident = $this->last();
        $this->assertSame([IncidentType::Connection, 2], [$incident->type, $incident->attempts]);

        Queue::fake();
        $retry = app(IncidentRetry::class);
        $this->assertSame(['retried', 'busy'], [$retry->retry($incident->id), $retry->retry($incident->id)]);
        Queue::assertPushed(CheckCourier::class, 1);

        app()->call([new CheckCourier($this->seller->id, $incident->connection_id, true), 'handle']);
        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertNull($incident->fresh()->resolved_by, 'solved alone');
    }

    public function test_a_connection_never_made_is_not_lost(): void
    {
        $this->as($this->seller, fn () => Connection::create(['kind' => 'courier', 'company' => 'demo_a', 'credentials' => ['key' => 'x']])->failed('rejected'));
        $this->assertSame(0, Incident::withoutGlobalScope('seller')->count());
    }

    public function test_an_order_badly_received_is_listed_without_its_content(): void
    {
        $send = function (string $key, string $body) {
            $time = now()->timestamp;

            return $this->call('POST', route('store.orders', $this->store->public_id), content: $body, server: $this->transformHeadersToServerVars([
                'Content-Type' => 'application/json', 'X-MyFlow-Time' => $time, 'X-MyFlow-Signature' => hash_hmac('sha256', "$time.$body", $key),
            ]));
        };
        $send('cle-secrete-atlas', '{"number":"1","customer":{"name":"Cliente Secrète"}}')->assertStatus(422);
        $incident = $this->last();
        $this->assertSame([IncidentType::Order, 'bad_order'], [$incident->type, $incident->reason]);
        $this->assertStringNotContainsString('Secrète', json_encode($incident->getAttributes()));
        $this->assertSame('impossible', app(IncidentRetry::class)->retry($incident->id));

        $send('mauvaise', '{}')->assertStatus(401);
        $this->assertSame([IncidentType::Connection, 'bad_key'], [$this->last()->type, $this->last()->reason]);
        Livewire::test(Errors::class)->assertSee('Site Atlas')->assertDontSee('cle-secrete-atlas')->assertDontSee('Cliente Secrète');
    }

    public function test_a_status_not_sent_to_the_store_is_sent_again(): void
    {
        $spy = SpyStore::register();
        $this->store->forceFill(['company' => 'spy_store'])->save();
        $spy->before = fn () => throw new WrongAccess;
        $this->confirm($this->order());
        $incident = $this->last();
        $this->assertSame([IncidentType::DeliveryStatus, 'status_refused', 1], [$incident->type, $incident->reason, $incident->attempts]);

        $spy->before = null;
        $this->assertSame('retried', app(IncidentRetry::class)->retry($incident->id));
        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertSame(1, count(array_unique(array_map(fn ($one) => $one->id, $spy->told))), 'the same identifier, so the store can ignore a repeat');
        $this->assertSame('sent', StatusNotice::withoutGlobalScope('seller')->sole()->state);
    }

    public function test_a_company_that_misses_one_question_is_not_yet_an_error(): void
    {
        $spy = $this->courier();
        $this->turnOn('confirm_ship');
        $this->confirm($this->order());
        $parcel = Parcel::withoutGlobalScope('seller')->sole();
        $spy->answer = fn () => throw new NoAnswer;
        $ask = fn () => app()->call([new AskParcel($this->seller->id, $parcel->id), 'handle']);
        $ask();
        $ask();
        Livewire::test(Errors::class)->assertSee(__('admin.errors.none'));
        $ask();
        $incident = $this->last();
        Livewire::test(Errors::class)->assertSee('Livreur Espion ne dit pas où est le colis.');

        $spy->answer = null;
        $asked = $spy->asked;
        $this->assertSame('retried', app(IncidentRetry::class)->retry($incident->id));
        $this->assertSame($asked + 1, $spy->asked);
        $this->assertNotNull($incident->fresh()->resolved_at);
    }

    // The list

    /** @param array<string, mixed> $with */
    private function write(Seller $seller, array $with = []): int
    {
        static $n = 0;

        return DB::table('incidents')->insertGetId([...['seller_id' => $seller->id, 'type' => 'order', 'reason' => 'bad_order', 'key' => 'test:'.++$n, 'attempts' => 1, 'happened_at' => now(), 'last_at' => now()], ...$with]);
    }

    public function test_filters_and_pages_work_together(): void
    {
        $other = $this->shop('Boutique Rif');
        for ($i = 1; $i <= 25; $i++) {
            $this->write($this->seller, ['last_at' => now()->subMinutes($i)]);
        }
        $connection = $this->write($other, ['type' => 'connection', 'reason' => 'bad_key', 'last_at' => now()->subDays(3)]);
        $solved = $this->write($other, ['last_at' => now()->subDays(40), 'resolved_at' => now()]);
        $shown = fn ($page) => $page->viewData('incidents');

        $page = Livewire::test(Errors::class);
        $this->assertSame([26, 20], [$shown($page)->total(), $shown($page)->count()]);
        $this->assertSame($shown($page)->sortByDesc('last_at')->pluck('id')->all(), $shown($page)->pluck('id')->all(), 'newest first');
        $page->set('boutique', (string) $this->seller->id)->set('type', 'order')->call('nextPage');
        $this->assertSame([25, 5, 2], [$shown($page)->total(), $shown($page)->count(), $shown($page)->currentPage()]);
        // Another filter goes back to the first page.
        $page->set('type', 'connection');
        $this->assertSame([0, 1], [$shown($page)->total(), $shown($page)->currentPage()]);
        $page->assertSee(__('admin.errors.none_found'))->call('clear')->assertDontSee(__('admin.errors.none_found'));

        $ids = fn (array $filters) => $shown(Livewire::withQueryParams($filters)->test(Errors::class))->pluck('id')->all();
        $this->assertSame([$connection], $ids(['boutique' => $other->id]));
        $this->assertSame([$connection, $solved], $ids(['boutique' => $other->id, 'etat' => 'toutes']));
        $this->assertSame([$solved], $ids(['etat' => 'resolues']));
        $this->assertSame([], $ids(['boutique' => $other->id, 'periode' => '1']));
        $this->assertSame([$connection], $ids(['boutique' => $other->id, 'periode' => '7', 'etat' => 'toutes']));
        // Whatever is typed in the address
        $this->assertSame([], $ids(['boutique' => "1' or 1=1", 'type' => 'x']));
        $this->assertCount(20, $ids(['periode' => 'x']));

        // The last error of the last page leaves.
        $last = Livewire::withQueryParams(['boutique' => $this->seller->id, 'page' => 2])->test(Errors::class);
        foreach ($shown($last)->pluck('id') as $id) {
            $last->call('resolve', $id);
        }
        $this->assertSame([20, 1], [$shown($last)->total(), $shown($last)->currentPage()]);
        $this->get('/administration')->assertSee('data-open-errors>21<', false);
    }

    public function test_every_reason_has_its_words(): void
    {
        $id = $this->write($this->seller, ['attempts' => null]);
        foreach (IncidentType::cases() as $type) {
            $this->assertTrue(Lang::has("admin.errors.types.{$type->value}"));
            foreach (__("admin.errors.reasons.{$type->value}") as $reason => $words) {
                $this->assertCount(2, $words);
                DB::table('incidents')->where('id', $id)->update(['type' => $type->value, 'reason' => $reason, 'attempts' => $reason === 'no_news' ? 3 : null]);
                Livewire::test(Errors::class)->assertOk()->assertDontSee('admin.errors.');
                $this->assertStringNotContainsString(':name', implode(' ', Incident::withoutGlobalScope('seller')->sole()->words()));
            }
        }
    }

    // What was already wrong before this page existed

    public function test_the_migration_copies_the_open_problems_once(): void
    {
        $this->failedMessage('EL-1');
        $this->messenger->before = fn () => throw new NoAnswer;
        $this->order('EL-2');
        $this->as($this->seller, fn () => $this->store->fresh()->failed('bad_key'));
        $keys = fn () => Incident::withoutGlobalScope('seller')->orderBy('key')->pluck('key')->all();
        $before = $keys();
        $this->assertCount(3, $before);
        DB::table('incidents')->delete();

        $migration = require database_path('migrations/2027_01_05_000001_create_incidents.php');
        $migration->copyOpenProblems();
        $migration->copyOpenProblems();

        $this->assertSame($before, $keys());
        $this->assertSame([null], Incident::withoutGlobalScope('seller')->distinct()->pluck('attempts')->all());
        Livewire::test(Errors::class)->assertSee(__('admin.errors.attempts_unknown'));
        $failed = Incident::withoutGlobalScope('seller')->where('reason', 'unknown')->sole();
        $this->messenger->before = null;
        $this->assertSame('retried', app(IncidentRetry::class)->retry($failed->id));
        $this->assertCount(1, $this->messenger->sent);
        $this->assertSame(2, Message::withoutGlobalScope('seller')->count());
    }
}
