<?php

namespace App\Automations;

use App\Enums\OrderStatus;
use App\Models\Order;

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
            ! preg_match('/^(\+212|00212|0)[5-8]\d{8}$/D', (string) preg_replace('/[\s.\-]/', '', $order->customer_phone)) => 'address_incomplete',
            default => null,
        };
    }
}
