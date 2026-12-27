<?php

namespace App\Messaging;

use App\Models\Order;

interface Messenger
{
    public function send(Order $order, string $text): void;

    public function isSimulated(): bool;
}
