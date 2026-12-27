<?php

namespace App\Messaging;

use App\Exceptions\NotDelivered;
use App\Models\Order;

interface Messenger
{
    /**
     * @param  array{yes: string, no: string, call?: string}|null  $buttons  the answers offered, if it is a question
     * @param  string  $key  always the same for this message, for services that recognise a repeated request
     *
     * @throws NotDelivered when the message surely was not sent
     */
    public function send(Order $order, string $text, ?array $buttons, string $key): void;

    public function isSimulated(): bool;
}
