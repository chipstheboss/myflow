<?php

namespace App\Couriers;

use App\Enums\ParcelStatus;
use DateTimeInterface;

/** One status given by a company. */
final readonly class StatusNews
{
    /**
     * @param  string  $original  the company's own word, exactly as received
     * @param  DateTimeInterface|null  $at  when it happened, if the company says it: this is how late news is recognised
     * @param  string|null  $id  the company's identifier for this news, if it has one: this is how repeated news is recognised
     * @param  string|null  $reference  our own reference, if the company repeats it
     */
    public function __construct(
        public string $trackingNumber,
        public ParcelStatus $status,
        public string $original,
        public ?DateTimeInterface $at = null,
        public ?string $id = null,
        public ?string $reference = null,
    ) {}
}
