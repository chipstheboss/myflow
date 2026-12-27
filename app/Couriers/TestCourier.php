<?php

namespace App\Couriers;

use App\Enums\ParcelStatus;
use SensitiveParameter;

/** For the test mode, which works before any company is connected. It is not in the list of companies. */
class TestCourier extends Connector
{
    public const CODE = 'test';

    public function name(): string
    {
        return __('couriers.test');
    }

    public function fields(): array
    {
        return [];
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function createParcel(#[SensitiveParameter] array $access, ParcelRequest $parcel): CreatedParcel
    {
        return new CreatedParcel(self::trackingNumber($parcel->reference));
    }

    public static function trackingNumber(string $reference): string
    {
        return 'TEST-'.str_pad((string) preg_replace('/\D/', '', $reference), 6, '0', STR_PAD_LEFT);
    }

    /** @return list<ParcelStatus> where the seller can move the fake parcel */
    public static function next(?ParcelStatus $status): array
    {
        return match ($status) {
            ParcelStatus::Created => [ParcelStatus::PickedUp],
            ParcelStatus::PickedUp => [ParcelStatus::OutForDelivery],
            ParcelStatus::OutForDelivery => [ParcelStatus::Delivered, ParcelStatus::DeliveryFailed],
            ParcelStatus::DeliveryFailed => [ParcelStatus::OutForDelivery, ParcelStatus::Returned],
            ParcelStatus::Delivered => [ParcelStatus::Returned],
            default => [],
        };
    }
}
