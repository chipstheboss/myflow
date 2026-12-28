<?php

namespace App\Enums;

/** The six columns a seller sees. Each one groups statuses: nothing is saved, and no order changes. */
enum OrderStage: string
{
    case New = 'nouvelle';
    case Waiting = 'attente';
    case Confirmed = 'confirmee';
    case Delivery = 'livraison';
    case Delivered = 'livree';
    case Ended = 'terminee';

    /** @return list<OrderStatus> */
    public function statuses(): array
    {
        return match ($this) {
            self::New => [OrderStatus::Received],
            self::Waiting => [OrderStatus::AwaitingReply, OrderStatus::ToCall],
            self::Confirmed => [OrderStatus::Confirmed, OrderStatus::ParcelCreated],
            // The company may try a failed delivery again.
            self::Delivery => [OrderStatus::Shipped, OrderStatus::OutForDelivery, OrderStatus::Refused],
            self::Delivered => [OrderStatus::Delivered],
            self::Ended => [OrderStatus::Cancelled, OrderStatus::Returned],
        };
    }

    public function label(): string
    {
        return __('orders.stages.'.match ($this) {
            self::New => 'new', self::Waiting => 'waiting', self::Confirmed => 'confirmed',
            self::Delivery => 'delivery', self::Delivered => 'delivered', self::Ended => 'ended',
        });
    }

    /** Nothing more to do: the newest come first. Elsewhere, the ones that have waited longest do. */
    public function isOver(): bool
    {
        return in_array($this, [self::Delivered, self::Ended], true);
    }
}
