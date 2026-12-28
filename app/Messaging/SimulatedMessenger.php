<?php

namespace App\Messaging;

use App\Models\Order;
use Carbon\CarbonInterface;

/** Sends nothing: the text is shown in the order's journey. */
class SimulatedMessenger implements Messenger
{
    public function problem(string $source, ?array $buttons): ?string
    {
        return null;
    }

    public function pausedUntil(): ?CarbonInterface
    {
        return null;
    }

    public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string
    {
        return null;
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
