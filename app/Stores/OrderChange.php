<?php

namespace App\Stores;

use App\Enums\OrderStatus;

/** What a store corrected in an order. Null: it said nothing about it. */
final readonly class OrderChange
{
    /**
     * @param  ?OrderStatus  $status  only a cancellation has an effect: the rest is MyFlow's own work
     * @param  ?string  $cause  the id of our own message, when the store only repeats what we told it
     */
    public function __construct(
        public ?string $name = null,
        public ?string $phone = null,
        public ?string $city = null,
        public ?string $address = null,
        public ?OrderStatus $status = null,
        public ?string $cause = null,
    ) {}

    /** @return array<string, ?string> */
    public function toArray(): array
    {
        return ['status' => $this->status?->value] + get_object_vars($this);
    }

    /** @param array<string, ?string> $data */
    public static function fromArray(array $data): self
    {
        return new self(...['status' => OrderStatus::tryFrom((string) $data['status'])] + $data);
    }
}
