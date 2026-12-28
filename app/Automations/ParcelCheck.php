<?php

namespace App\Automations;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\Phone;

class ParcelCheck
{
    /** Why no parcel may be created for this order, or null. The city is checked by Couriers::city. */
    public static function problem(Order $order): ?string
    {
        return match (true) {
            $order->status !== OrderStatus::Confirmed => 'not_confirmed',
            // A street or a place, not only a number or a word.
            mb_strlen(trim($order->address)) < 10 || ! preg_match('/\pL{3}/u', $order->address),
            trim($order->customer_name) === '' || trim($order->city) === '',
            Phone::clean($order->customer_phone) === null => 'address_incomplete',
            // The company collects dirhams.
            $order->currency !== 'MAD' => 'other_currency',
            default => null,
        };
    }
}
