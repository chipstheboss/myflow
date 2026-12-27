<?php

namespace App\Services;

use App\Couriers\Courier;
use App\Couriers\SimulatedCourier;
use App\Messaging\Messenger;
use App\Messaging\SimulatedMessenger;
use App\Models\Order;
use InvalidArgumentException;

/** Chooses the real or simulated version. A test order never gets a real one. */
class Drivers
{
    public function courier(?Order $order = null): Courier
    {
        return match ($order?->is_test ? 'simulated' : config('myflow.courier')) {
            'simulated' => new SimulatedCourier,
            default => throw new InvalidArgumentException('Unknown COURIER_DRIVER.'),
        };
    }

    public function messenger(Order $order): Messenger
    {
        return match ($order->is_test ? 'simulated' : config('myflow.messenger')) {
            'simulated' => new SimulatedMessenger,
            default => throw new InvalidArgumentException('Unknown MESSENGER_DRIVER.'),
        };
    }
}
