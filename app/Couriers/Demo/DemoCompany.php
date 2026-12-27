<?php

namespace App\Couriers\Demo;

use App\Couriers\Connector;
use App\Couriers\CreatedParcel;
use App\Couriers\ParcelRequest;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\RateLimited;
use App\Exceptions\WrongAccess;
use App\Models\DemoParcel;
use SensitiveParameter;

/**
 * A company that does not exist. The keys REFUS, PANNE and LIMITE show a refused key, a timeout and too many requests.
 * It remembers its parcels in "demo_parcels", which the rest of MyFlow never reads: it must ask, like for a real company.
 */
abstract class DemoCompany extends Connector
{
    /** @var array<string, ParcelStatus> its own words */
    public const WORDS = [];

    /** @return list<string> what can happen after this word */
    abstract public function next(string $word): array;

    public function isSimulated(): bool
    {
        return true;
    }

    protected function access(#[SensitiveParameter] array $access): void
    {
        match ($access['key'] ?? '') {
            '', 'REFUS' => throw new WrongAccess,
            'PANNE' => throw new NoAnswer,
            'LIMITE' => throw new RateLimited(60),
            default => null,
        };
    }

    protected function remember(#[SensitiveParameter] array $access, ParcelRequest $parcel, string $trackingNumber): CreatedParcel
    {
        $created = DemoParcel::create([
            'company' => $this->name(), 'reference' => $parcel->reference, 'tracking_number' => $trackingNumber,
            'word' => array_key_first(static::WORDS), 'moved_at' => now(), 'updates_to' => $parcel->updatesTo,
        ]);
        // The worst case: the parcel exists, but we never learn it.
        if ($access['key'] === 'PANNE') {
            throw new NoAnswer;
        }

        return new CreatedParcel($created->tracking_number, $created->word);
    }

    protected function parcel(string $trackingNumber): DemoParcel
    {
        return DemoParcel::where(['company' => $this->name(), 'tracking_number' => $trackingNumber])->first() ?? throw new NoAnswer;
    }
}
