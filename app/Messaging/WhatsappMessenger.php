<?php

namespace App\Messaging;

use App\Exceptions\NotDelivered;
use App\Models\Connection;
use App\Models\Order;
use App\Support\Phone;
use Carbon\CarbonInterface;

/** The seller's own WhatsApp number. Only a text already accepted by Meta can leave. */
class WhatsappMessenger implements Messenger
{
    public function __construct(private WhatsappTemplates $templates) {}

    public function problem(string $source, ?array $buttons): ?string
    {
        $connection = Connection::whatsapp();
        if (! $connection?->usable()) {
            return $connection?->verified_at !== null && $connection->problem !== null ? 'whatsapp_rejected' : 'whatsapp_missing';
        }

        return match ($this->templates->for($connection, $source, $buttons ?? [])->status) {
            'approved' => null,
            'rejected' => 'template_refused',
            default => 'template_waiting',
        };
    }

    public function pausedUntil(): ?CarbonInterface
    {
        $until = Connection::whatsapp()?->paused_until;

        return $until?->isFuture() ? $until : null;
    }

    public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string
    {
        $connection = Connection::whatsapp();
        $phone = Phone::clean($order->customer_phone);
        if (! $connection?->usable() || $phone === null) {
            throw new NotDelivered;
        }
        $template = $this->templates->for($connection, $source, $buttons ?? []);

        return (new WhatsappApi($connection->credentials))->send($phone, $template->name, $template->language, $this->templates->values($source, $order));
    }

    public function isSimulated(): bool
    {
        return false;
    }
}
