<?php

namespace App\Stores;

use DateTimeImmutable;

/** An order as MyFlow understands it, whichever store it comes from. The store itself is the connection. */
final readonly class IncomingOrder
{
    public const CASH = 'cash_on_delivery';

    public const PAID = 'paid';

    /** The store's own identifier: with the store, it identifies the order. The number is only what people read. */
    public string $id;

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
        ?string $id = null,
        public string $currency = 'MAD',
        public string $payment = self::CASH,
        public ?DateTimeImmutable $date = null,
    ) {
        $this->id = $id ?? $number;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['date' => $this->date?->format(DATE_ATOM)] + get_object_vars($this);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(...['date' => $data['date'] === null ? null : new DateTimeImmutable($data['date'])] + $data);
    }
}
