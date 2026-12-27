<?php

namespace App\Couriers;

/** What a company needs to know about a parcel. */
final readonly class ParcelRequest
{
    /**
     * @param  string  $reference  always the same for one order: give it to companies that recognise a repeated request
     * @param  string  $city  the company's own identifier, or the written city if it has no list
     * @param  string  $total  to collect from the customer, in dirhams
     * @param  string|null  $updatesTo  where the company can send its news
     */
    public function __construct(
        public string $reference,
        public string $name,
        public string $phone,
        public string $address,
        public string $city,
        public string $total,
        public string $contents,
        public ?string $updatesTo = null,
    ) {}
}
