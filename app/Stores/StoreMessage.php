<?php

namespace App\Stores;

use DateTimeImmutable;

/** One thing a store told us: a new order, or a change to one. */
final readonly class StoreMessage
{
    /** @param string $id the same when the store sends it again */
    private function __construct(
        public string $id,
        public string $orderId,
        public DateTimeImmutable $at,
        public ?IncomingOrder $order,
        public ?OrderChange $change,
    ) {}

    public static function order(string $id, IncomingOrder $order, DateTimeImmutable $at): self
    {
        return new self($id, $order->id, $at, $order, null);
    }

    public static function change(string $id, string $orderId, OrderChange $change, DateTimeImmutable $at): self
    {
        return new self($id, $orderId, $at, null, $change);
    }
}
