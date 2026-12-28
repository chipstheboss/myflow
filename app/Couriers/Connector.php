<?php

namespace App\Couriers;

use App\Enums\CourierFeature;
use App\Exceptions\NotSupported;
use SensitiveParameter;

/** A company that offers nothing optional. Override only what the real one offers. */
abstract class Connector implements Courier
{
    /** The words for each one are in lang/fr/couriers.php. All of them are encrypted, and "key" is hidden while typed. */
    public const FIELDS = ['public_key', 'key', 'customer_number', 'pickup_city'];

    /** @var list<CourierFeature> */
    protected const FEATURES = [];

    public function fields(): array
    {
        return ['key'];
    }

    public function help(string $field): string
    {
        return __("couriers.fields.$field.".($this->isSimulated() ? 'simulated' : 'help'));
    }

    public function supports(CourierFeature $feature): bool
    {
        return in_array($feature, static::FEATURES, true);
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function askEvery(): int
    {
        return 15;
    }

    public function check(#[SensitiveParameter] array $access): void
    {
        throw new NotSupported;
    }

    public function status(#[SensitiveParameter] array $access, string $trackingNumber): StatusNews
    {
        throw new NotSupported;
    }

    public function find(#[SensitiveParameter] array $access, string $reference): ?CreatedParcel
    {
        throw new NotSupported;
    }

    public function cancel(#[SensitiveParameter] array $access, string $trackingNumber): void
    {
        throw new NotSupported;
    }

    public function cities(#[SensitiveParameter] array $access): array
    {
        throw new NotSupported;
    }

    public function readUpdates(#[SensitiveParameter] array $access, callable $header, string $body): array
    {
        throw new NotSupported;
    }
}
