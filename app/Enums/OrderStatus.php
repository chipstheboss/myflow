<?php

namespace App\Enums;

/** The part of docs/architecture.md built so far. Delivery statuses come with the order journey. */
enum OrderStatus: string
{
    case Received = 'received';
    case AwaitingReply = 'awaiting_reply';
    case ToCall = 'to_call';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case ParcelCreated = 'parcel_created';

    public function label(): string
    {
        return __("orders.status.{$this->value}");
    }
}
