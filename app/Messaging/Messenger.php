<?php

namespace App\Messaging;

use App\Exceptions\NotDelivered;
use App\Models\Order;
use Carbon\CarbonInterface;

interface Messenger
{
    /**
     * What must be settled before this text can leave. Nothing is asked from the outside service here.
     *
     * @param  string  $source  the seller's text, with words like {client}
     * @param  array<string, string>|null  $buttons
     * @return string|null a key of alerts
     */
    public function problem(string $source, ?array $buttons): ?string;

    /** The service asked to be left alone until then. */
    public function pausedUntil(): ?CarbonInterface;

    /**
     * @param  array{yes: string, no: string, change?: string, call?: string}|null  $buttons  the answers offered, if it is a question
     * @param  string  $key  always the same for this message, for services that recognise a repeated request
     * @param  string  $source  the same text before its words were replaced
     * @return string|null the service's own identifier for this message
     *
     * @throws NotDelivered when the message surely was not sent
     */
    public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string;

    public function isSimulated(): bool;
}
