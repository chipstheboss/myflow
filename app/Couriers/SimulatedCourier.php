<?php

namespace App\Couriers;

use App\Models\Order;
use SensitiveParameter;

/** Contacts nobody. The keys REFUS and PANNE show the two kinds of problem. */
class SimulatedCourier implements Courier
{
    public function check(#[SensitiveParameter] array $credentials): ?string
    {
        return match ($credentials['key']) {
            'REFUS' => 'rejected',
            'PANNE' => 'unavailable',
            default => null,
        };
    }

    public function createParcel(Order $order): string
    {
        return 'TEST-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
