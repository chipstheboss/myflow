<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use DateTimeInterface;

/** Writes to an order already locked by the caller. Used only by OrderFlow and the automation engine. */
class OrderWriter
{
    /**
     * @param  ?DateTimeInterface  $at  when it really happened, if the company said it
     * @return bool false when the order cannot move there, so nothing changed
     */
    public function change(Order $order, OrderStatus $status, ?DateTimeInterface $at = null): bool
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

        return $order->save();
    }

    public function record(Order $order, string $type, string $source, bool $simulated = false, ?string $text = null, ?string $detail = null): void
    {
        $order->steps()->create(compact('type', 'source', 'simulated', 'text', 'detail'));
    }
}
