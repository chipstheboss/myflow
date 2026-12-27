<?php

namespace App\Couriers;

use App\Models\Order;
use SensitiveParameter;

interface Courier
{
    /**
     * Check the seller's access details without creating anything.
     *
     * @param  array{key: string, customer_id: ?string}  $credentials
     * @return string|null a problem ("rejected" or "unavailable"), or null when accepted
     */
    public function check(#[SensitiveParameter] array $credentials): ?string;

    /** @return string the tracking number */
    public function createParcel(Order $order): string;

    public function isSimulated(): bool;
}
