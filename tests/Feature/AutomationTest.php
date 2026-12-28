<?php

namespace Tests\Feature;

use App\Automations\Definition;
use App\Automations\Engine;
use App\Automations\Templates;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Exceptions\NotDelivered;
use App\Jobs\AdvanceRun;
use App\Jobs\CheckNoAnswer;
use App\Jobs\HandleOrderEvent;
use App\Messaging\SimulatedMessenger;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Parcel;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Couriers\SpyCourier;
use Tests\TestCase;

/** Everything goes through Redis and a real worker, with a fake clock. The services only write down what they are asked. */
class AutomationTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Connection $store;

    private object $messenger;

    private SpyCourier $courier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        config(['queue.default' => 'redis']);
        Queue::connection('redis')->clear('default');

        $this->messenger = new class extends SimulatedMessenger
        {
            public array $sent = [];

            public ?Closure $before = null;

            public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string
            {
                $this->before && ($this->before)();
                $this->sent[] = ['text' => $text, 'buttons' => $buttons, 'key' => $key, 'at' => now()->format('d H:i')];

                return null;
            }
        };
        $this->courier = SpyCourier::register();
        $this->app->instance(SimulatedMessenger::class, $this->messenger);

        $this->seller = Seller::factory()->create(['shop_name' => 'Boutique Essai'])->fresh();
        $this->actingAs($this->seller);
        $this->store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x']]);
        // A company the application has never heard of: automations must not notice.
        Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'x'], 'cities' => $this->courier->cities([])])->succeeded(true);
        $this->seller->update(['courier' => 'spy']);
    }

    protected function tearDown(): void
    {
        Queue::connection('redis')->clear('default');
        parent::tearDown();
    }

    private function automation(array $definition, bool $active = true): Automation
    {
        $automation = Automation::create(['template' => 'test-'.Automation::count()]);
        $automation->publish($definition);
        $active && $automation->update(['active' => true, 'activated_at' => now()]);

        return $automation;
    }

    private function turnOn(string ...$templates): void
    {
        foreach ($templates as $template) {
            Templates::activate(Templates::for($template));
        }
    }

    private function order(string $number = 'EL-1', array $with = []): Order
    {
        return $this->flow()->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat',
            'address' => '1 rue de l’Exemple', 'total' => '199.00', 'items' => [['name' => 'Montre Atlas', 'quantity' => 1, 'unit_price' => '199.00']],
            'isTest' => false, ...$with,
        ]), $this->store->id);
    }

    private function flow(): OrderFlow
    {
        return app(OrderFlow::class);
    }

    /** What the worker does until nothing is due. It has no logged-in seller. */
    private function work(): void
    {
        auth()->logout();
        $this->artisan('queue:work', ['connection' => 'redis', '--stop-when-empty' => true, '--sleep' => 0]);
        $this->actingAs($this->seller);
    }

    private function later(string $time): void
    {
        $this->travelTo(now()->modify($time));
        $this->work();
    }

    private function deliver(Order $order, ParcelStatus ...$statuses): void
    {
        foreach ($statuses as $status) {
            $this->flow()->courierUpdated($order, $status);
            $this->work();
        }
    }

    private static function message(string $text = 'Bonjour {client}'): array
    {
        return ['do' => 'send_message', 'text' => $text];
    }

    private static function on(string $event, array ...$steps): array
    {
        return ['start' => ['event' => $event], 'steps' => $steps];
    }

    // The five ready-made automations

    public function test_confirm_then_ship(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->assertSame([], $this->messenger->sent, 'nothing happens outside the queue');

        $this->work();
        $this->assertSame(OrderStatus::AwaitingReply, $order->fresh()->status);
        $this->assertStringContainsString('Boutique Essai', $this->messenger->sent[0]['text']);
        $this->assertSame(['yes' => 'Oui, je confirme', 'no' => 'Non, j’annule', 'change' => 'Changer de produit'], $this->messenger->sent[0]['buttons']);
        $this->assertSame([], $this->courier->made);

        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->tracking_number);
        $this->assertCount(1, $this->courier->made);
        $this->assertSame('done', AutomationRun::sole()->status->value);
    }

    public function test_a_customer_who_says_no_gets_no_parcel(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->work();
        $this->flow()->customerReplied($order, false);
        $this->work();
        $this->assertSame([OrderStatus::Cancelled, []], [$order->fresh()->status, $this->courier->made]);
        $this->assertSame('cancelled', AutomationRun::sole()->reason);
    }

    public function test_remind_a_customer_who_does_not_answer(): void
    {
        $this->turnOn('confirm_ship', 'remind');
        $order = $this->order();
        $this->work();
        $this->later('+179 minutes');
        $this->assertCount(1, $this->messenger->sent);
        $this->later('+1 minute');
        $this->assertCount(2, $this->messenger->sent);
        $this->later('+3 hours');
        $this->assertSame(OrderStatus::ToCall, $order->fresh()->status);
        $this->assertStringContainsString('Client Essai ne répond pas', Alert::sole()->text);

        // A late yes still ships the order.
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
        $this->assertCount(2, $this->messenger->sent);
    }

    public function test_messages_and_alerts_during_delivery(): void
    {
        $this->turnOn('confirm_ship', 'out_for_delivery', 'delivery_failed', 'thanks');
        [$good, $bad] = [$this->order('EL-1'), $this->order('EL-2')];
        $this->work();
        $this->flow()->customerReplied($good, true);
        $this->flow()->customerReplied($bad, true);
        $this->work();
        $this->deliver($good, ParcelStatus::PickedUp, ParcelStatus::OutForDelivery);
        $this->assertStringContainsString('en route', $this->messenger->sent[2]['text']);

        $this->deliver($good, ParcelStatus::Delivered);
        $this->assertCount(3, $this->messenger->sent);
        $this->later('+2 hours');
        $this->assertStringContainsString('Merci', $this->messenger->sent[3]['text']);

        $this->deliver($bad, ParcelStatus::DeliveryFailed);
        $this->assertStringContainsString('EL-2 a échoué', Alert::sole()->text);
        $this->deliver($bad, ParcelStatus::Returned);
        $this->assertSame(OrderStatus::Returned, $bad->fresh()->status);
    }

    // Start events and conditions

    #[DataProvider('events')]
    public function test_every_event_starts_its_automation_once(string $event, array $path): void
    {
        $this->turnOn('confirm_ship');
        $this->automation(self::on($event, ['do' => 'alert_seller', 'text' => 'Vu']));
        $order = $this->order();
        $this->work();
        foreach ([...$path, ...$path] as $what) {
            is_bool($what) ? $this->flow()->customerReplied($order, $what) : $this->flow()->courierUpdated($order, $what);
            $this->work();
        }
        $this->assertSame(1, Alert::where('text', 'Vu')->count());
        $this->assertSame(2, AutomationRun::count());
    }

    public static function events(): array
    {
        return [
            ['order_received', []], ['customer_confirmed', [true]], ['customer_cancelled', [false]], ['parcel_created', [true]],
            ['out_for_delivery', [true, ParcelStatus::OutForDelivery]], ['delivered', [true, ParcelStatus::Delivered]],
            ['delivery_failed', [true, ParcelStatus::DeliveryFailed]], ['parcel_returned', [true, ParcelStatus::Returned]],
        ];
    }

    #[DataProvider('conditions')]
    public function test_all_conditions_must_be_true(array $conditions, bool $starts): void
    {
        $this->automation(self::on('order_received', self::message()) + ['conditions' => $conditions]);
        $this->order(with: ['city' => 'FES ']);
        $this->work();
        $this->assertCount($starts ? 1 : 0, $this->messenger->sent);
    }

    public static function conditions(): array
    {
        $is = fn ($field, $is, $value) => compact('field', 'is', 'value');

        return [
            'none' => [[], true],
            'total reached' => [[$is('total', 'at_least', 199)], true],
            'total too high' => [[$is('total', 'at_most', 198.99)], false],
            'city, written differently' => [[$is('city', 'one_of', ['Rabat', 'Fès'])], true],
            'other city' => [[$is('city', 'one_of', ['Rabat'])], false],
            'product' => [[$is('product', 'contains', 'atlas')], true],
            'other product' => [[$is('product', 'contains', 'sac')], false],
            'status' => [[$is('status', 'one_of', ['received'])], true],
            'all true' => [[$is('total', 'at_least', 100), $is('product', 'contains', 'montre')], true],
            'one false' => [[$is('total', 'at_least', 100), $is('product', 'contains', 'sac')], false],
        ];
    }

    // Never twice

    public function test_jobs_and_events_that_run_again_send_and_create_nothing_more(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->order();
        $this->work();
        $this->flow()->customerReplied($order, true);
        $this->flow()->customerReplied($order, true);
        $this->work();

        foreach (OrderEvent::all() as $event) {
            HandleOrderEvent::dispatch($this->seller->id, $event->id);
            // As if the event had been lost before it was marked as handled.
            $event->update(['processed_at' => null]);
            HandleOrderEvent::dispatch($this->seller->id, $event->id);
        }
        AdvanceRun::dispatch($this->seller->id, AutomationRun::sole()->id);
        $this->work();

        $this->assertCount(1, $this->messenger->sent);
        $this->assertCount(1, $this->courier->made);
        $this->assertSame(1, AutomationRun::count());
    }

    public function test_a_worker_that_dies_while_sending_never_sends_again(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        // The message leaves, then the worker stops before saving it.
        $this->dieDuring($this->messenger, $order);
        $this->assertSame('sending', Message::sole()->status);
        $this->messenger->before = fn () => $this->fail('sent again');

        $this->later('+30 seconds');
        $this->assertSame('sending', Message::sole()->status, 'another worker waits while the call may still be running');
        $this->travel(6)->minutes();
        $this->artisan('automations:recover');
        $this->work();
        $this->assertSame('uncertain', Message::sole()->status);
        $this->assertStringContainsString('ne sera pas renvoyé', Alert::sole()->text);

        // The customer did receive it: the order continues.
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertSame(OrderStatus::ParcelCreated, $order->fresh()->status);
    }

    public function test_a_worker_that_dies_while_creating_a_parcel_never_creates_a_second_one(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->work();
        $this->flow()->customerReplied($order, true);
        $this->dieDuring($this->courier, $order);
        $this->courier->before = fn () => $this->fail('created again');

        $this->travel(6)->minutes();
        $this->artisan('automations:recover');
        $this->work();
        $this->assertSame('uncertain', Parcel::sole()->status);
        $this->assertStringContainsString('créé chez Livreur Espion. Il faut le vérifier', Alert::sole()->text);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
    }

    /** Leaves the database exactly as a killed worker does: nothing after the call is saved. */
    private function dieDuring(object $service, Order $order): void
    {
        if (OrderEvent::whereNull('processed_at')->exists()) {
            app(Engine::class)->handle(OrderEvent::whereNull('processed_at')->value('id'));
        }
        $level = DB::transactionLevel();
        DB::listen(function () use (&$killed) {
            $killed && throw new KilledWorker;
        });
        $service->before = function () use (&$killed) {
            $killed = true;
            throw new KilledWorker;
        };
        try {
            app(Engine::class)->advance(AutomationRun::where('order_id', $order->id)->sole()->id);
            $this->fail('the worker should have died');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('KilledWorker', $e::class.$e->getPrevious()?->getMessage().$e->getMessage());
        } finally {
            $killed = false;
            $service->before = null;
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
        }
        Queue::connection('redis')->clear('default');
    }

    public function test_an_unclear_answer_from_the_courier_is_never_retried(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->work();
        $calls = 0;
        $this->courier->before = function () use (&$calls) {
            $calls++;
            throw new RuntimeException('timeout');
        };
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->later('+1 day');
        $this->assertSame([1, 'uncertain'], [$calls, Parcel::sole()->status]);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_everything_continues_after_redis_loses_its_jobs(): void
    {
        $this->turnOn('confirm_ship', 'remind');
        $order = $this->order();
        $lose = fn () => Queue::connection('redis')->clear('default');
        $lose();
        $this->later('+6 minutes');
        $this->assertSame([], $this->messenger->sent);
        $this->artisan('automations:recover');
        $this->work();
        $this->assertCount(1, $this->messenger->sent);

        $lose();
        $this->travel(183)->minutes();
        $this->artisan('automations:recover');
        $this->work();
        $this->assertCount(2, $this->messenger->sent);

        $lose();
        $this->travel(186)->minutes();
        $this->artisan('automations:recover');
        $this->artisan('automations:recover');
        $this->assertSame(1, Queue::connection('redis')->size(), 'no pile of copies');
        $this->work();
        $this->assertSame(OrderStatus::ToCall, $order->fresh()->status);
        $this->assertCount(2, $this->messenger->sent);
    }

    // Parcels

    #[DataProvider('badOrders')]
    public function test_no_parcel_for_an_incomplete_order(array $with, string $problem): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order(with: $with);
        $this->work();
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertSame([], $this->courier->made);
        $this->assertSame(__("alerts.$problem", ['number' => 'EL-1', 'company' => 'Livreur Espion']), Alert::whereNull('done_at')->sole()->text);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
    }

    public static function badOrders(): array
    {
        return [
            'no street' => [['address' => '12'], 'address_incomplete'],
            'only numbers' => [['address' => '12345 6789 10'], 'address_incomplete'],
            'unknown city' => [['city' => 'Paris'], 'city_unknown'],
        ];
    }

    public function test_an_unclear_phone_receives_nothing_until_the_seller_corrects_it(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order(with: ['customerPhone' => '12']);
        $this->work();
        $this->assertSame([[], OrderStatus::Received], [$this->messenger->sent, $order->fresh()->status]);
        $this->assertSame(__('alerts.phone_unclear', ['number' => 'EL-1']), Alert::whereNull('done_at')->sole()->text);

        $this->assertTrue($this->flow()->correct($order, 'Client Essai', '06 00 00 00 00', 'Rabat', '1 rue de l’Exemple'));
        $this->work();
        $this->assertSame([1, OrderStatus::AwaitingReply, '+212600000000'], [count($this->messenger->sent), $order->fresh()->status, $order->fresh()->customer_phone]);
        $this->assertSame(0, Alert::whereNull('done_at')->count());
    }

    public function test_no_parcel_before_the_order_is_confirmed(): void
    {
        $this->automation(self::on('order_received', ['do' => 'create_parcel']));
        $this->order();
        $this->work();
        $this->assertSame([], $this->courier->made);
        $this->assertSame('not_confirmed', AutomationRun::sole()->reason);
    }

    public function test_two_automations_create_one_parcel(): void
    {
        $this->turnOn('confirm_ship');
        $this->automation(self::on('customer_confirmed', ['do' => 'create_parcel']));
        $order = $this->order();
        $this->work();
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertCount(1, $this->courier->made);
        $this->assertSame(2, AutomationRun::where('status', 'done')->count());
    }

    // Reminders

    #[DataProvider('endings')]
    public function test_reminders_stop_when_the_customer_answers_or_the_order_is_cancelled(string $ending): void
    {
        $this->turnOn('confirm_remind', 'remind');
        $order = $this->order();
        $this->work();
        $this->travel(1)->hours();
        match ($ending) {
            'yes' => $this->flow()->customerReplied($order, true),
            'no' => $this->flow()->customerReplied($order, false),
            'cancelled' => $this->flow()->cancel($order),
        };
        $status = $order->fresh()->status;
        $this->later('+3 hours');
        $this->later('+1 day');
        $this->assertCount(1, $this->messenger->sent);
        $this->assertSame($status, $order->fresh()->status);
        $this->assertSame(0, Alert::count());
        $this->assertSame('stopped', AutomationRun::sole()->status->value);
    }

    public static function endings(): array
    {
        return [['yes'], ['no'], ['cancelled']];
    }

    public function test_an_answer_during_a_failed_reminder_drops_it(): void
    {
        $this->turnOn('confirm_remind');
        $order = $this->order();
        $this->work();
        $this->messenger->before = fn () => throw new NotDelivered;
        $this->later('+3 hours');
        $this->messenger->before = null;
        $this->flow()->customerReplied($order, true);
        $this->later('+1 day');
        $this->assertCount(1, $this->messenger->sent);
        $this->assertSame(['sent', 'dropped'], Message::oldest('id')->pluck('status')->all());
    }

    public function test_two_automations_never_send_the_same_text(): void
    {
        $this->turnOn('confirm_remind', 'remind');
        $this->order();
        $this->work();
        $this->later('+3 hours');
        $this->later('+3 hours');
        $this->assertCount(2, $this->messenger->sent);
        $this->assertSame(1, Alert::count());
    }

    public function test_a_yes_to_the_second_question_creates_the_parcel(): void
    {
        $this->turnOn('confirm_only');
        $this->automation([
            'start' => ['event' => 'no_answer', 'after_minutes' => 60],
            'steps' => [['do' => 'ask', 'text' => 'Toujours intéressé ?', 'yes' => 'Oui', 'no' => 'Non', 'wait_for_answer' => true], ['do' => 'create_parcel']],
        ]);
        $order = $this->order();
        $this->work();
        $this->later('+1 hour');
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertCount(1, $this->courier->made);
    }

    public function test_turning_on_a_reminder_never_writes_to_old_orders(): void
    {
        $this->turnOn('confirm_only');
        $this->order();
        $this->work();
        $this->travel(5)->hours();
        $this->turnOn('remind');
        $this->artisan('automations:recover');
        $this->work();
        $this->assertCount(1, $this->messenger->sent);
    }

    // Night

    #[DataProvider('hours')]
    public function test_customers_receive_nothing_at_night(string $utc, string $sentAt): void
    {
        $this->travelTo($utc);
        $this->turnOn('confirm_only');
        $this->order();
        $this->work();
        $this->assertCount($sentAt === now()->format('d H:i') ? 1 : 0, $this->messenger->sent);
        while ($this->messenger->sent === []) {
            $this->later('+30 minutes');
        }
        $this->assertSame($sentAt, $this->messenger->sent[0]['at']);
    }

    /** Morocco was one hour ahead of UTC until 20 September 2026, and is at UTC since. */
    public static function hours(): array
    {
        return [
            'last minute of the day' => ['2027-01-11 20:59:00', '11 20:59'],
            '21:00' => ['2027-01-11 21:00:00', '12 09:00'],
            'after midnight' => ['2027-01-12 00:30:00', '12 09:00'],
            '08:30' => ['2027-01-12 08:30:00', '12 09:00'],
            '09:00' => ['2027-01-12 09:00:00', '12 09:00'],
            'summer 2026, 21:00 in Morocco' => ['2026-07-01 20:00:00', '02 08:00'],
            'summer 2026, 09:00 in Morocco' => ['2026-07-02 08:00:00', '02 08:00'],
        ];
    }

    public function test_the_night_does_not_delay_parcels_and_alerts(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->work();
        $this->travelTo('2027-01-11 23:00:00');
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->assertCount(1, $this->courier->made);
    }

    public function test_an_answer_during_the_night_stops_the_morning_reminder(): void
    {
        $this->travelTo('2027-01-11 19:00:00');
        $this->turnOn('confirm_remind');
        $order = $this->order();
        $this->work();
        $this->later('+3 hours');
        $this->flow()->customerReplied($order, false);
        $this->travelTo('2027-01-12 09:00:00');
        $this->work();
        $this->assertCount(1, $this->messenger->sent);
    }

    // Limits

    public function test_a_customer_receives_five_messages_at_most(): void
    {
        foreach (range(0, 1) as $i) {
            $this->automation(self::on('order_received', ...array_map(fn ($n) => self::message("Message $i-$n"), range(1, 4))));
        }
        $this->order();
        $this->order('EL-2');
        $this->work();
        $this->assertCount(10, $this->messenger->sent);
        $this->assertSame([5, 5], [Message::where('order_id', Order::min('id'))->count(), Message::where('order_id', Order::max('id'))->count()]);
        $this->assertSame(2, Alert::where('key', 'problem:message_limit')->count());
    }

    public function test_automations_never_start_one_another_by_changing_a_status(): void
    {
        $this->automation(self::on('order_received', ['do' => 'change_status', 'to' => 'confirmed'], self::message('Confirmée')));
        $this->automation(self::on('customer_confirmed', ['do' => 'change_status', 'to' => 'cancelled'], self::message('Annulée')));
        $order = $this->order();
        $this->work();
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertSame(['Confirmée'], array_column($this->messenger->sent, 'text'));
        $this->assertSame(1, AutomationRun::count());
    }

    public function test_late_or_repeated_news_never_moves_an_order_back(): void
    {
        $this->turnOn('confirm_ship', 'out_for_delivery', 'thanks');
        $order = $this->order();
        $this->deliver($order, ParcelStatus::Delivered);
        $this->assertSame(OrderStatus::AwaitingReply, $order->fresh()->status);
        $this->flow()->customerReplied($order, true);
        $this->work();
        $this->deliver($order, ParcelStatus::Delivered, ParcelStatus::OutForDelivery, ParcelStatus::Delivered);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->later('+1 day');
        $this->assertCount(2, $this->messenger->sent);
    }

    // Versions

    public function test_a_started_run_finishes_with_its_old_version(): void
    {
        $steps = fn (string $text) => self::on('order_received', ['do' => 'wait', 'minutes' => 60], self::message($text));
        $automation = $this->automation($steps('Ancien'));
        $this->order('EL-1');
        $this->work();
        $automation->publish($steps('Nouveau'));
        $this->order('EL-2');
        $this->work();
        $this->later('+1 hour');
        $this->assertEqualsCanonicalizing(['Ancien', 'Nouveau'], array_column($this->messenger->sent, 'text'));
        $this->assertSame([1, 2], DB::table('automation_versions')->orderBy('number')->pluck('number')->all());

        $this->expectException(LogicException::class);
        $automation->fresh()->version->update(['definition' => []]);
    }

    public function test_turning_an_automation_off_lets_started_runs_finish(): void
    {
        $automation = $this->automation(self::on('order_received', ['do' => 'wait', 'minutes' => 60], self::message()));
        $this->order('EL-1');
        $this->work();
        $automation->update(['active' => false]);
        $this->order('EL-2');
        $this->later('+1 hour');
        $this->assertCount(1, $this->messenger->sent);
    }

    // Definitions are only data

    #[DataProvider('badDefinitions')]
    public function test_a_definition_that_is_not_allowed_is_refused(array $definition): void
    {
        $automation = Automation::create(['template' => 'test']);
        try {
            $automation->publish($definition);
            $this->fail('accepted');
        } catch (ValidationException $e) {
            $this->assertStringNotContainsString('validation.', $e->getMessage());
            $this->assertStringNotContainsString('automations.errors', $e->getMessage());
        }
        $this->assertDatabaseCount('automation_versions', 0);
    }

    public static function badDefinitions(): array
    {
        $on = fn (array ...$steps) => self::on('order_received', ...$steps);
        $if = fn (array $condition) => $on(self::message()) + ['conditions' => [$condition]];

        return [
            'empty' => [[]],
            'no step' => [$on()],
            'nine steps' => [$on(...array_map(fn ($n) => self::message("Message $n"), range(1, 9)))],
            'two events' => [['start' => ['event' => ['order_received', 'delivered']], 'steps' => [self::message()]]],
            'unknown event' => [self::on('eval', self::message())],
            'unknown step' => [$on(['do' => 'run_code', 'text' => 'phpinfo()'])],
            'extra field' => [$on(self::message() + ['code' => 'phpinfo()'])],
            'extra setting' => [$on(self::message()) + ['php' => 'phpinfo()']],
            'steps with names' => [['start' => ['event' => 'order_received'], 'steps' => ['a' => self::message()]]],
            'step is a text' => [['start' => ['event' => 'order_received'], 'steps' => ['send_message']]],
            'code in a text' => [$on(self::message('{{ $order->seller }}'))],
            'unknown word' => [$on(self::message('{password}'))],
            'text is a list' => [$on(['do' => 'send_message', 'text' => ['a']])],
            'text too long' => [$on(self::message(str_repeat('a', 1001)))],
            'wait too long' => [$on(['do' => 'wait', 'minutes' => 999999], self::message())],
            'negative wait' => [$on(['do' => 'wait', 'minutes' => -5], self::message())],
            'useless wait' => [$on(self::message(), ['do' => 'wait', 'minutes' => 5])],
            'status said by the courier' => [$on(['do' => 'change_status', 'to' => 'delivered'])],
            'two parcels' => [$on(['do' => 'create_parcel'], ['do' => 'create_parcel'])],
            'parcel after a parcel' => [self::on('delivered', ['do' => 'create_parcel'])],
            'question after delivery' => [self::on('delivered', ['do' => 'ask', 'text' => 'a', 'yes' => 'b', 'no' => 'c', 'wait_for_answer' => true])],
            'same text twice' => [$on(self::message(), self::message())],
            'no answer without a time' => [self::on('no_answer', self::message())],
            'time on another event' => [['start' => ['event' => 'delivered', 'after_minutes' => 5], 'steps' => [self::message()]]],
            'unknown condition' => [$if(['field' => 'password', 'is' => 'one_of', 'value' => ['a']])],
            'wrong comparison' => [$if(['field' => 'total', 'is' => 'contains', 'value' => 5])],
            'total is a text' => [$if(['field' => 'total', 'is' => 'at_least', 'value' => '5; DROP TABLE orders'])],
            'unknown status' => [$if(['field' => 'status', 'is' => 'one_of', 'value' => ['paid']])],
        ];
    }

    public function test_ready_made_automations_and_eight_steps_are_accepted(): void
    {
        foreach ([...Templates::LIBRARY, ...Templates::SETUP] as $template) {
            $this->assertNotNull(Templates::for($template)->version_id);
        }
        $this->assertCount(8, Definition::validate(self::on('order_received', ...array_map(fn ($n) => self::message("$n"), range(1, 8))))['steps']);
    }

    public function test_a_customers_name_is_never_read_as_a_word_to_replace(): void
    {
        $this->automation(self::on('order_received', self::message('Bonjour {client}')));
        $this->order(with: ['customerName' => '{total} {{ 7*7 }}']);
        $this->work();
        $this->assertSame('Bonjour {total} {{ 7*7 }}', $this->messenger->sent[0]['text']);
    }

    // Failures

    public function test_failures_are_retried_with_longer_delays_then_kept_and_can_be_retried(): void
    {
        $this->turnOn('confirm_only');
        $tries = [];
        $this->messenger->before = function () use (&$tries) {
            $tries[] = now()->timestamp;
            throw new NotDelivered('down');
        };
        $this->order();
        $this->work();
        foreach (AdvanceRun::BACKOFF as $seconds) {
            $this->later('+'.($seconds - 1).' seconds');
            $this->later('+1 second');
        }
        $this->assertSame(AdvanceRun::BACKOFF, array_map(fn ($a, $b) => $b - $a, array_slice($tries, 0, -1), array_slice($tries, 1)));
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame('failed', AutomationRun::sole()->status->value);
        $this->assertStringContainsString('pas marché', Alert::sole()->text);

        $this->messenger->before = null;
        $this->artisan('queue:retry', ['id' => ['all']]);
        $this->work();
        $this->assertCount(1, $this->messenger->sent);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame(OrderStatus::AwaitingReply, Order::sole()->status);
        $this->assertSame(1, Message::count());
    }

    // Other sellers

    public function test_another_sellers_jobs_automations_and_alerts_stay_out_of_reach(): void
    {
        $this->turnOn('confirm_ship', 'remind');
        $order = $this->order();
        $this->work();
        $run = AutomationRun::sole();
        $alert = Alert::create(['order_id' => $order->id, 'key' => 'x', 'text' => 'Appelez Client Essai']);
        $other = Seller::factory()->create()->fresh();
        app(Tenant::class)->run($other->id, fn () => $this->turnOn('confirm_ship'));

        foreach ([new AdvanceRun($other->id, $run->id), new HandleOrderEvent($other->id, $run->event_id), new CheckNoAnswer($other->id, $order->id, 1)] as $job) {
            try {
                app()->call([$job, 'handle']);
                $this->fail('found');
            } catch (ModelNotFoundException) {
            }
        }

        $this->get('/')->assertSee('Appelez Client Essai');
        $this->actingAs($other)->get('/')->assertDontSee('Appelez Client Essai');
        $this->post(route('alerts.done', $alert->id))->assertNotFound();
        $this->assertSame(0, Message::count() + AutomationRun::count() + OrderEvent::count() + Alert::count());

        $this->actingAs($this->seller);
        $this->assertSame(2, Automation::where('active', true)->count());
        $this->post(route('alerts.done', $alert->id))->assertRedirect();
        $this->assertNotNull($alert->fresh()->done_at);
    }

    public function test_only_one_automation_questions_new_orders(): void
    {
        $this->turnOn('confirm_only', 'confirm_remind');
        $this->assertSame(['confirm_remind'], Automation::where('active', true)->pluck('template')->all());
    }

    public function test_a_deleted_automation_finishes_its_orders_and_starts_no_other(): void
    {
        $this->turnOn('confirm_ship');
        $order = $this->order();
        $this->work();
        Automation::sole()->remove();
        app(OrderFlow::class)->customerReplied($order->fresh(), true);
        $this->work();
        $this->assertSame(1, Parcel::count());
        $this->order('EL-2');
        $this->work();
        $this->assertSame(1, AutomationRun::count());
    }
}

class KilledWorker extends \Error
{
    protected $message = 'KilledWorker';
}
