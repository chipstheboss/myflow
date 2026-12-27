<?php

namespace App\Messaging;

use App\Models\Order;

/** Sends nothing: the text is shown in the order's journey. */
class SimulatedMessenger implements Messenger
{
    public function send(Order $order, string $text): void {}

    public function isSimulated(): bool
    {
        return true;
    }
}
