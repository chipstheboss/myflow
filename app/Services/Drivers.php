<?php

namespace App\Services;

use App\Messaging\Messenger;
use App\Messaging\SimulatedMessenger;
use App\Messaging\WhatsappMessenger;
use App\Models\Connection;
use App\Models\Order;
use InvalidArgumentException;

/** Chooses the real or simulated messages. A test order never gets the real ones. Couriers::choose does the same for parcels. */
class Drivers
{
    public function messenger(Order $order): Messenger
    {
        // Once connected, it stays the seller's WhatsApp, even broken: a customer must never miss a message believed to be sent.
        $live = ! $order->is_test && Connection::whatsapp()?->live_since !== null;

        return match ($live ? 'whatsapp' : ($order->is_test ? 'simulated' : config('myflow.messenger'))) {
            'whatsapp' => app(WhatsappMessenger::class),
            'simulated' => app(SimulatedMessenger::class),
            default => throw new InvalidArgumentException('Unknown MESSENGER_DRIVER.'),
        };
    }
}
