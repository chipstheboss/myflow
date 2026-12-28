<?php

namespace App\Stores;

use App\Enums\StoreFeature;
use App\Enums\StoreMode;
use App\Exceptions\NotSupported;
use DateTimeInterface;
use SensitiveParameter;

/** A store that offers nothing optional. Override only what the real one offers. Its words are in lang/fr/stores/{code}.php. */
abstract class Connector implements Store
{
    /** The words for each one are in lang/fr/stores.php. All of them are encrypted. */
    public const FIELDS = ['status_address'];

    /** @var list<StoreFeature> */
    protected const FEATURES = [];

    /** @var list<string> */
    protected const STEPS = ['address', 'key', 'check', 'order'];

    public function name(): string
    {
        return $this->word('name');
    }

    public function about(): string
    {
        return $this->word('about');
    }

    public function mode(): StoreMode
    {
        return StoreMode::Sends;
    }

    public function steps(): array
    {
        return static::STEPS;
    }

    public function step(string $step): string
    {
        return $this->word("steps.$step");
    }

    public function fields(): array
    {
        return [];
    }

    public function supports(StoreFeature $feature): bool
    {
        return in_array($feature, static::FEATURES, true);
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function read(#[SensitiveParameter] array $access, callable $header, string $body): StoreMessage
    {
        throw new NotSupported;
    }

    public function recentOrders(#[SensitiveParameter] array $access, DateTimeInterface $since): array
    {
        throw new NotSupported;
    }

    public function canSendStatus(#[SensitiveParameter] array $access): bool
    {
        return $this->supports(StoreFeature::SendStatus);
    }

    public function sendStatus(#[SensitiveParameter] array $access, StatusMessage $message): void
    {
        throw new NotSupported;
    }

    public function testOrder(#[SensitiveParameter] array $access): array
    {
        throw new NotSupported;
    }

    private function word(string $key): string
    {
        return __('stores/'.array_search(static::class, config('stores.types'), true).".$key");
    }
}
