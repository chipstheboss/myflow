<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use DateTimeInterface;

/** Writes to an order already locked by the caller. Used only by OrderFlow and the automation engine. */
class OrderWriter
{
    public function __construct(private StoreOutbox $outbox) {}

    /**
     * @param  ?DateTimeInterface  $at  when it really happened, if the company said it
     * @param  bool  $tellStore  false when the store itself said it
     * @return bool false when the order cannot move there, so nothing changed
     */
    public function change(Order $order, OrderStatus $status, ?DateTimeInterface $at = null, bool $tellStore = true): bool
    {
        if (! $order->status->canBecome($status)) {
            return false;
        }

        $order->status = $status;
        $order->status_changed_at = now();
        if (in_array($status, [OrderStatus::Confirmed, OrderStatus::Cancelled], true)) {
            $order->answered_at ??= now();
        }
        $stop = match ($status) {
            OrderStatus::Confirmed, OrderStatus::Shipped, OrderStatus::OutForDelivery, OrderStatus::Delivered => "{$status->value}_at",
            default => null,
        };
        if ($stop !== null) {
            $order->$stop ??= $at ?? now();
        }

        $order->save();
        if ($status === OrderStatus::Cancelled) {
            Incidents::orderCancelled($order);
        }
        if ($tellStore) {
            $this->outbox->changed($order);
        }

        return true;
    }

    public function record(Order $order, string $type, string $source, bool $simulated = false, ?string $text = null, ?string $detail = null): void
    {
        $order->steps()->create(compact('type', 'source', 'simulated', 'text', 'detail'));
    }
}
