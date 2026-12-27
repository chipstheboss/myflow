<?php

namespace App\Enums;

/** The same words for every delivery company. The company's own word is always kept beside it. */
enum ParcelStatus: string
{
    case Created = 'created';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case DeliveryFailed = 'delivery_failed';
    case Returned = 'returned';
    case Unknown = 'unknown';

    /** Companies may skip steps, and may try again after a failed delivery. Anything else is late news. */
    public function canBecome(self $next): bool
    {
        $rest = [self::PickedUp, self::InTransit, self::OutForDelivery, self::Delivered, self::DeliveryFailed, self::Returned];

        return in_array($next, [self::Unknown, ...match ($this) {
            self::Created, self::Unknown => [self::Created, ...$rest],
            self::PickedUp => $rest,
            self::InTransit, self::DeliveryFailed => array_slice($rest, 1),
            self::OutForDelivery => array_slice($rest, 2),
            self::Delivered => [self::Delivered, self::Returned],
            self::Returned => [self::Returned],
        }], true);
    }

    public function orderStatus(): ?OrderStatus
    {
        return match ($this) {
            self::PickedUp, self::InTransit => OrderStatus::Shipped,
            self::OutForDelivery => OrderStatus::OutForDelivery,
            self::Delivered => OrderStatus::Delivered,
            self::DeliveryFailed => OrderStatus::Refused,
            self::Returned => OrderStatus::Returned,
            self::Created, self::Unknown => null,
        };
    }
}
