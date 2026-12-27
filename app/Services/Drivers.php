<?php

namespace App\Services;

use App\Messaging\Messenger;
use App\Messaging\SimulatedMessenger;
use App\Models\Order;
use InvalidArgumentException;

/** Chooses the real or simulated messages. A test order never gets the real ones. Couriers::choose does the same for parcels. */
class Drivers
{
    public function messenger(Order $order): Messenger
    {
        return match ($order->is_test ? 'simulated' : config('myflow.messenger')) {
            'simulated' => app(SimulatedMessenger::class),
            default => throw new InvalidArgumentException('Unknown MESSENGER_DRIVER.'),
        };
    }
}
