<?php

namespace Tests\Feature\Stores;

use App\Enums\OrderStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\WrongAccess;
use App\Support\PublicAddress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Stores\StoreContract;

/** The format is ours: docs/webhooks.md. */
class CustomSiteTest extends StoreContract
{
    private const ORDER = [
        'number' => 1001, 'customer' => ['name' => 'Client Essai', 'phone' => '06 00 00 00 00'], 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
        'total' => 199.5, 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => 199.5]],
    ];

    private string $how = 'ok';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(PublicAddress::class, new class extends PublicAddress
        {
            protected function resolve(string $host): array
            {
                return ['93.184.215.14'];
            }
        });
        Http::fake(['boutique.example.com/*' => fn () => match ($this->how) {
            'ok' => Http::response('', 204), 'refused' => Http::response('', 404), 'moved' => Http::response('', 302, ['Location' => 'http://127.0.0.1']),
            'slow down' => Http::response('', 429), 'busy' => Http::response('', 503), 'timeout' => Http::failedConnection(),
        }]);
    }

    protected function code(): string
    {
        return 'custom_site';
    }

    protected function access(): array
    {
        return ['key' => 'fausse-cle-de-boutique', 'status_address' => 'https://boutique.example.com/secret-adresse'];
    }

    protected function sends(string $key, int $time, array $content = self::ORDER): array
    {
        $body = json_encode($content);

        return ['headers' => ['X-MyFlow-Time' => (string) $time, 'X-MyFlow-Signature' => hash_hmac('sha256', "$time.$body", $key)], 'body' => $body];
    }

    protected function sendsIncomplete(string $key, int $time): array
    {
        return $this->sends($key, $time, ['customer' => ['name' => 'Client Essai']] + self::ORDER);
    }

    protected function answers(string $how): void
    {
        $this->how = $how;
    }

    private function understood(array $content)
    {
        ['headers' => $headers, 'body' => $body] = $this->sends($this->access()['key'], now()->timestamp, $content);

        return $this->store()->read($this->access(), fn (string $name) => $headers[$name] ?? null, $body);
    }

    public function test_the_optional_details_are_kept(): void
    {
        $order = $this->understood(self::ORDER + ['id' => 'abc-9', 'currency' => 'EUR', 'payment' => 'paid', 'date' => '2027-01-10T08:00:00+01:00', 'test' => true])->order;
        $this->assertSame(['abc-9', '1001', 'EUR', 'paid', true, '2027-01-10T07:00:00+00:00'], [
            $order->id, $order->number, $order->currency, $order->payment, $order->isTest, $order->date->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM),
        ]);
        $plain = $this->understood(self::ORDER)->order;
        $this->assertSame(['1001', 'MAD', 'cash_on_delivery', false, null], [$plain->id, $plain->currency, $plain->payment, $plain->isTest, $plain->date]);
    }

    public function test_a_change_says_only_what_changed(): void
    {
        $change = $this->understood(['event' => 'order.updated', 'delivery_id' => 'd-1', 'number' => 1001, 'city' => 'Fès', 'cause' => 'avis-1']);
        $this->assertSame(['d-1', '1001', null, 'Fès', null, 'avis-1'], [$change->id, $change->orderId, $change->order, $change->change->city, $change->change->phone, $change->change->cause]);
        $cancel = $this->understood(['event' => 'order.cancelled', 'delivery_id' => 'd-2', 'id' => 7]);
        $this->assertSame(['7', OrderStatus::Cancelled], [$cancel->orderId, $cancel->change->status]);
    }

    #[DataProvider('unclear')]
    public function test_what_is_not_clear_is_refused(array $content, string $field): void
    {
        try {
            $this->understood($content);
            $this->fail('It was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public static function unclear(): array
    {
        return [
            'nothing' => [[], 'number'],
            'negative total' => [['total' => -1] + self::ORDER, 'total'],
            'unknown payment' => [['payment' => 'later'] + self::ORDER, 'payment'],
            'unknown event' => [['event' => 'order.deleted', 'delivery_id' => 'd', 'id' => '1'], 'event'],
            'a change without its id' => [['event' => 'order.updated', 'number' => '1001'], 'delivery_id'],
            'a change to no order' => [['event' => 'order.updated', 'delivery_id' => 'd'], 'id'],
            'no product' => [['items' => []] + self::ORDER, 'items'],
            'too many products' => [['items' => array_fill(0, 51, self::ORDER['items'][0])] + self::ORDER, 'items'],
        ];
    }

    public function test_the_status_is_signed_and_keeps_its_id(): void
    {
        $this->store()->sendStatus($this->access(), $this->notice());
        $this->travel(5)->minutes();
        $this->store()->sendStatus($this->access(), $this->notice());
        $ids = [];
        Http::assertSent(function (Request $request) use (&$ids) {
            $time = $request->header('X-MyFlow-Time')[0];
            $ids[] = $request['delivery_id'];

            return $request['event'] === 'order.status' && $request['status'] === 'parcel_created' && $request['tracking_number'] === 'SUIVI-1'
                && $request->header('X-MyFlow-Signature')[0] === hash_hmac('sha256', "$time.{$request->body()}", $this->access()['key']);
        });
        Http::assertSentCount(2);
        $this->assertSame(['avis-1'], array_unique($ids));
    }

    public function test_a_redirection_is_never_followed_and_a_busy_site_is_asked_again(): void
    {
        foreach (['moved' => NoAnswer::class, 'slow down' => NoAnswer::class, 'refused' => WrongAccess::class] as $how => $class) {
            $this->answers($how);
            try {
                $this->store()->sendStatus($this->access(), $this->notice());
                $this->fail($how);
            } catch (NoAnswer|WrongAccess $e) {
                $this->assertInstanceOf($class, $e, $how);
            }
        }
        Http::assertSentCount(3);
    }
}
