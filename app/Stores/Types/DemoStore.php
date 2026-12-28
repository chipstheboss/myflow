<?php

namespace App\Stores\Types;

use App\Enums\StoreFeature;
use App\Stores\FakeOrder;
use App\Stores\IncomingOrder;
use App\Stores\StatusMessage;
use DateTimeInterface;
use SensitiveParameter;

/** A shop that does not exist, to try everything. It speaks like CustomSite, and nothing leaves this server. */
class DemoStore extends CustomSite
{
    protected const FEATURES = [StoreFeature::Receive, StoreFeature::Import, StoreFeature::SendStatus, StoreFeature::SendTracking, StoreFeature::TestOrder];

    protected const STEPS = ['check'];

    public function fields(): array
    {
        return [];
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function canSendStatus(#[SensitiveParameter] array $access): bool
    {
        return true;
    }

    public function sendStatus(#[SensitiveParameter] array $access, StatusMessage $message): void {}

    /** Always the same three, so that asking twice adds nothing. */
    public function recentOrders(#[SensitiveParameter] array $access, DateTimeInterface $since): array
    {
        return array_map(fn (int $i) => new IncomingOrder(
            "DEMO-$i", "Cliente Essai $i", '+212600000000', ['Rabat', 'Fès', 'Agadir'][$i - 1], "$i rue de l’Exemple", '199.00',
            [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']], true, date: now()->subDays($i)->toDateTimeImmutable(),
        ), [1, 2, 3]);
    }

    public function testOrder(#[SensitiveParameter] array $access): array
    {
        $order = FakeOrder::make();
        $body = json_encode([
            'id' => $order->id, 'number' => $order->number, 'customer' => ['name' => $order->customerName, 'phone' => $order->customerPhone],
            'city' => $order->city, 'address' => $order->address, 'total' => $order->total, 'items' => $order->items, 'test' => true,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $time = (string) now()->timestamp;

        return ['headers' => ['Content-Type' => 'application/json', 'X-MyFlow-Time' => $time, 'X-MyFlow-Signature' => self::sign($access['key'], $time, $body)], 'body' => $body];
    }
}
