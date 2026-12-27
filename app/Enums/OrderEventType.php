<?php

namespace App\Enums;

/** Everything that can start an automation. */
enum OrderEventType: string
{
    case Received = 'order_received';
    case CustomerConfirmed = 'customer_confirmed';
    case CustomerCancelled = 'customer_cancelled';
    case NoAnswer = 'no_answer';
    case ParcelCreated = 'parcel_created';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case DeliveryFailed = 'delivery_failed';
    case ParcelReturned = 'parcel_returned';

    /** An order at one of these statuses has moved on: a late message about this event would be wrong. */
    public function outdatedBy(OrderStatus $status): bool
    {
        return in_array($status, match ($this) {
            self::ParcelCreated, self::OutForDelivery => [OrderStatus::Delivered, OrderStatus::Refused, OrderStatus::Returned],
            self::Delivered => [OrderStatus::Returned],
            self::DeliveryFailed => [OrderStatus::Delivered, OrderStatus::Returned],
            default => [],
        }, true);
    }

    public function isAfterParcel(): bool
    {
        return in_array($this, [self::ParcelCreated, self::OutForDelivery, self::Delivered, self::DeliveryFailed, self::ParcelReturned], true);
    }
}
