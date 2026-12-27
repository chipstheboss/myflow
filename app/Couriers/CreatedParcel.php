<?php

namespace App\Couriers;

final readonly class CreatedParcel
{
    /** @param string|null $original the company's own word for the first status */
    public function __construct(public string $trackingNumber, public ?string $original = null) {}
}
