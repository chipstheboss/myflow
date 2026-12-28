<?php

namespace App\Messaging;

use App\Automations\Definition;
use App\Enums\OrderStatus;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Services\OrderFlow;
use App\Support\Phone;

/** What a customer answered, and what happened to a message. Meta may repeat any of it, in any sequence. */
class WhatsappInbox
{
    public function __construct(private OrderFlow $flow) {}

    /** @param array<string, mixed> $news already proven to come from Meta */
    public function read(Connection $connection, array $news): void
    {
        foreach ((array) ($news['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                // An account may hold several numbers: only this one is the seller's shop.
                if (($change['field'] ?? null) !== 'messages' || ($value['metadata']['phone_number_id'] ?? null) !== $connection->credentials['number_id']) {
                    continue;
                }
                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    if (($status['status'] ?? null) === 'failed' && $message = $this->message($status['id'] ?? null)) {
                        $this->flow->messageNotDelivered($message);
                    }
                }
                foreach ((array) ($value['messages'] ?? []) as $answer) {
                    is_array($answer) && $this->answer($answer);
                }
            }
        }
    }

    /** @param array<string, mixed> $answer */
    private function answer(array $answer): void
    {
        $question = $this->message($answer['context']['id'] ?? null);
        $phone = Phone::clean('+'.ltrim((string) ($answer['from'] ?? ''), '+'));
        $order = $question?->order;

        if (($answer['type'] ?? null) === 'button') {
            $label = (string) ($answer['button']['payload'] ?? '');
            // We may not know the message: its sending had no clear answer. Then only one order must be waiting.
            $order ??= $this->onlyOneWaiting($phone);
            if ($order === null) {
                return;
            }
            $button = array_search($label, $this->buttons($order, $question), true);
            if ($button !== false && $this->flow->customerPressed($order, $button)) {
                return;
            }
            if ($button !== false && $this->flow->alreadyDone($order->refresh(), $button)) {
                return;
            }
            $this->flow->customerWrote($order, $label, (string) ($answer['id'] ?? ''));

            return;
        }

        // Nobody guesses what a written answer means: the seller reads it.
        $order ??= $phone === null ? null : $this->orders($phone)->latest('id')->first();
        if ($order !== null && ! in_array($answer['type'] ?? null, ['reaction', 'system', 'unsupported', null], true)) {
            $this->flow->customerWrote($order, $answer['type'] === 'text' ? (string) ($answer['text']['body'] ?? '') : '', (string) ($answer['id'] ?? ''));
        }
    }

    private function message(mixed $id): ?Message
    {
        return is_string($id) && $id !== '' ? Message::with('order')->where('external_id', $id)->first() : null;
    }

    private function onlyOneWaiting(?string $phone): ?Order
    {
        $orders = $phone === null ? collect() : $this->orders($phone)->whereNotNull('asked_at')
            ->whereIn('status', [OrderStatus::AwaitingReply, OrderStatus::ToCall])->limit(2)->get();

        return $orders->count() === 1 ? $orders->first() : null;
    }

    private function orders(string $phone)
    {
        return Order::fromStore()->where('is_test', false)->where('customer_phone', $phone)->whereHas('messages');
    }

    /** @return array<string, string> as the customer saw them */
    private function buttons(Order $order, ?Message $question): array
    {
        $questions = $question === null ? Message::where('order_id', $order->id)->latest('id')->get() : collect([$question]);
        foreach ($questions as $message) {
            $step = AutomationRun::with('version')->find($message->run_id)?->definition()->steps()[$message->position] ?? null;
            if (($step['do'] ?? null) === 'ask') {
                return Definition::buttons($step);
            }
        }

        return [];
    }
}
