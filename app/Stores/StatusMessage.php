<?php

namespace App\Stores;

use App\Enums\OrderStatus;
use DateTimeInterface;

/** What we tell a store about its order. */
final readonly class StatusMessage
{
    /** @param string $id the same for every try */
    public function __construct(
        public string $id,
        public string $orderId,
        public string $number,
        public OrderStatus $status,
        public ?string $trackingNumber,
        public ?string $company,
        public DateTimeInterface $at,
    ) {}
}
