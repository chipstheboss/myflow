<?php

namespace App\Stores;

/** An order as MyFlow understands it, whichever store it comes from. */
final readonly class IncomingOrder
{
    /** @param list<array{name: string, quantity: int, unit_price: string}> $items */
    public function __construct(
        public string $number,
        public string $customerName,
        public string $customerPhone,
        public string $city,
        public string $address,
        public string $total,
        public array $items,
        public bool $isTest,
    ) {}
}
