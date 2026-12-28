<?php

namespace Tests\Stores;

use App\Enums\OrderStatus;
use App\Enums\StoreFeature;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotSupported;
use App\Exceptions\WrongAccess;
use App\Exceptions\WrongTime;
use App\Stores\IncomingOrder;
use App\Stores\StatusMessage;
use App\Stores\Store;
use App\Stores\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Throwable;

/** Every type of store must pass all of these tests. See docs/add-a-store.md. */
abstract class StoreContract extends TestCase
{
    use RefreshDatabase;

    /** The word used in config/stores.php. */
    abstract protected function code(): string;

    /** @return array<string, string> fake access details that the store accepts */
    abstract protected function access(): array;

    /** What the store sends for its order "1001", with this key and at this time. @return array{headers: array<string, string>, body: string} */
    abstract protected function sends(string $key, int $time): array;

    /** The same, but without the customer's phone. @return array{headers: array<string, string>, body: string} */
    abstract protected function sendsIncomplete(string $key, int $time): array;

    /** Make the store answer our status with "ok", "refused", "busy" or "timeout". */
    protected function answers(string $how): void
    {
        $this->markTestIncomplete('answers() is needed by a store that is told the statuses.');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        // A real connector must fake its answers: a test never reaches a store.
        Http::preventStrayRequests();
    }

    protected function store(): Store
    {
        return app(Stores::class)->find($this->code());
    }

    private function needs(StoreFeature $feature): void
    {
        if (! $this->store()->supports($feature)) {
            $this->markTestSkipped("This store does not offer: {$feature->name}.");
        }
    }

    /** @param array{headers: array<string, string>, body: string} $request */
    private function read(array $request)
    {
        $headers = array_change_key_case($request['headers']);

        return $this->store()->read($this->access(), fn (string $name) => $headers[strtolower($name)] ?? null, $request['body']);
    }

    private function thrown(callable $work): ?Throwable
    {
        try {
            $work();
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    public function test_its_words_exist(): void
    {
        $store = $this->store();
        $words = ['name' => $store->name(), 'about' => $store->about()];
        foreach ($store->steps() as $step) {
            $words["steps.$step"] = $store->step($step);
        }
        foreach ($words as $key => $text) {
            $this->assertNotSame("stores/{$this->code()}.$key", $text);
            $this->assertNotSame('', trim($text));
        }
        foreach ($store->fields() as $field) {
            $this->assertTrue(Lang::has("stores.$field.label"), $field);
        }
    }

    public function test_what_it_does_not_offer_is_refused_clearly(): void
    {
        $calls = [
            [StoreFeature::Receive, fn (Store $store) => $store->read($this->access(), fn () => null, '')],
            [StoreFeature::Import, fn (Store $store) => $store->recentOrders($this->access(), now()->subDays(30))],
            [StoreFeature::SendStatus, fn (Store $store) => $store->sendStatus($this->access(), $this->notice())],
            [StoreFeature::TestOrder, fn (Store $store) => $store->testOrder($this->access())],
        ];
        $offered = 0;
        foreach ($calls as [$feature, $call]) {
            if ($this->store()->supports($feature)) {
                $offered++;

                continue;
            }
            $this->assertInstanceOf(NotSupported::class, $this->thrown(fn () => $call($this->store())), $feature->name);
        }
        $this->assertLessThanOrEqual(count($calls), $offered);
    }

    public function test_a_signed_order_is_understood(): void
    {
        $this->needs(StoreFeature::Receive);
        $first = $this->read($this->sends($this->access()['key'], now()->timestamp));
        $this->assertNull($first->change);
        $this->assertSame('1001', $first->order->number);
        $this->assertSame($first->orderId, $first->order->id);
        foreach ([$first->order->customerName, $first->order->customerPhone, $first->order->city, $first->order->address] as $text) {
            $this->assertNotSame('', trim($text));
        }
        $this->assertMatchesRegularExpression('/^\d+(\.\d{1,2})?$/D', $first->order->total);
        $this->assertNotSame([], $first->order->items);
        // Sent again later, it is recognised.
        $this->travel(1)->minutes();
        $this->assertSame($first->id, $this->read($this->sends($this->access()['key'], now()->timestamp))->id);
    }

    public function test_only_the_store_itself_is_believed(): void
    {
        $this->needs(StoreFeature::Receive);
        $good = $this->sends($this->access()['key'], now()->timestamp);
        $refused = [
            'another key' => $this->sends('une-autre-cle', now()->timestamp),
            'no signature' => ['headers' => [], 'body' => $good['body']],
            'changed on the way' => ['headers' => $good['headers'], 'body' => str_replace('1001', '1002', $good['body'])],
        ];
        foreach ($refused as $case => $request) {
            $this->assertInstanceOf(WrongAccess::class, $this->thrown(fn () => $this->read($request)), $case);
        }
        foreach ([-1, 1] as $way) {
            $late = $this->sends($this->access()['key'], now()->timestamp + $way * (config('stores.signature_seconds') + 1));
            $this->assertInstanceOf(WrongTime::class, $this->thrown(fn () => $this->read($late)));
        }
    }

    public function test_an_incomplete_order_is_refused_without_saying_what_it_contains(): void
    {
        $this->needs(StoreFeature::Receive);
        $error = $this->thrown(fn () => $this->read($this->sendsIncomplete($this->access()['key'], now()->timestamp)));
        $this->assertInstanceOf(ValidationException::class, $error);
        $this->assertStringNotContainsString('Client Essai', json_encode($error->errors()));
    }

    public function test_recent_orders_are_the_same_each_time(): void
    {
        $this->needs(StoreFeature::Import);
        $ids = fn () => array_map(fn (IncomingOrder $order) => $order->id, $this->store()->recentOrders($this->access(), now()->subDays(30)));
        $this->assertNotSame([], $ids());
        $this->assertSame($ids(), array_values(array_unique($ids())));
    }

    public function test_its_test_order_passes_its_own_check_and_is_marked_as_a_test(): void
    {
        $this->needs(StoreFeature::TestOrder);
        $this->assertTrue($this->read($this->store()->testOrder($this->access()))->order->isTest);
    }

    public function test_a_status_reaches_the_store_or_the_reason_is_clear(): void
    {
        $this->needs(StoreFeature::SendStatus);
        $logs = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });
        $this->assertTrue($this->store()->canSendStatus($this->access()));
        $this->answers('ok');
        $this->assertNull($this->thrown(fn () => $this->store()->sendStatus($this->access(), $this->notice())));
        if ($this->store()->isSimulated()) {
            return;
        }
        foreach (['refused' => WrongAccess::class, 'busy' => NoAnswer::class, 'timeout' => NoAnswer::class] as $how => $class) {
            $this->answers($how);
            $error = $this->thrown(fn () => $this->store()->sendStatus($this->access(), $this->notice()));
            $this->assertInstanceOf($class, $error, $how);
            foreach ($this->access() as $secret) {
                $this->assertStringNotContainsString($secret, $error->getMessage().implode($logs));
            }
        }
    }

    protected function notice(): StatusMessage
    {
        return new StatusMessage('avis-1', '1001', '1001', OrderStatus::ParcelCreated, 'SUIVI-1', 'Livreur Démo A', now());
    }
}
