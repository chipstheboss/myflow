<?php

namespace App\Enums;

/** Described in docs/architecture.md. */
enum OrderStatus: string
{
    case Received = 'received';
    case AwaitingReply = 'awaiting_reply';
    case ToCall = 'to_call';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case ParcelCreated = 'parcel_created';
    case Shipped = 'shipped';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Refused = 'refused';
    case Returned = 'returned';

    /** An order only moves forward. The courier may skip steps, such as Shipped. */
    public function canBecome(self $next): bool
    {
        $delivery = [self::Shipped, self::OutForDelivery, self::Delivered, self::Refused, self::Returned];

        return in_array($next, match ($this) {
            self::Received => [self::AwaitingReply, self::ToCall, self::Confirmed, self::Cancelled],
            self::AwaitingReply => [self::ToCall, self::Confirmed, self::Cancelled],
            self::ToCall => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::ParcelCreated, self::Cancelled],
            self::ParcelCreated => $delivery,
            self::Shipped => array_slice($delivery, 1),
            self::OutForDelivery => array_slice($delivery, 2),
            self::Delivered => [self::Returned],
            // The courier may try again.
            self::Refused => [self::OutForDelivery, self::Delivered, self::Returned],
            self::Cancelled, self::Returned => [],
        }, true);
    }

    public function label(): string
    {
        return __("orders.status.{$this->value}");
    }

    /** "info" has not started, "wait" needs an answer, "ship" is with the delivery company, "bad" went wrong or was cancelled. */
    public function tone(): string
    {
        return match ($this) {
            self::AwaitingReply, self::ToCall => 'wait',
            self::Received => 'info',
            self::ParcelCreated, self::Shipped, self::OutForDelivery => 'ship',
            self::Confirmed, self::Delivered => 'ok',
            self::Refused, self::Cancelled, self::Returned => 'bad',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Received => 'inbox',
            self::AwaitingReply => 'clock',
            self::ToCall => 'phone',
            self::Confirmed => 'check',
            self::Cancelled, self::Refused => 'cross',
            self::ParcelCreated => 'box',
            self::Shipped => 'truck',
            self::OutForDelivery => 'pin',
            self::Delivered => 'home',
            self::Returned => 'return',
        };
    }
}
