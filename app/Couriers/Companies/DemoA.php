<?php

namespace App\Couriers\Companies;

use App\Couriers\CreatedParcel;
use App\Couriers\Demo\DemoCompany;
use App\Couriers\ParcelRequest;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use App\Models\DemoParcel;
use DateTimeImmutable;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;
use UnexpectedValueException;

/** Simulated. One key, sends its news itself, recognises a repeated request, and can cancel. It cannot be asked for a status. */
class DemoA extends DemoCompany
{
    protected const FEATURES = [CourierFeature::Check, CourierFeature::Updates, CourierFeature::Cancel, CourierFeature::Cities];

    public const WORDS = [
        'CREATED' => ParcelStatus::Created, 'PICKED_UP' => ParcelStatus::PickedUp, 'IN_TRANSIT' => ParcelStatus::InTransit,
        'OUT_FOR_DELIVERY' => ParcelStatus::OutForDelivery, 'DELIVERED' => ParcelStatus::Delivered,
        'FAILED' => ParcelStatus::DeliveryFailed, 'RETURNED' => ParcelStatus::Returned,
    ];

    private const CITIES = [
        'Agadir', 'Al Hoceïma', 'Beni Mellal', 'Berkane', 'Berrechid', 'Bouskoura', 'Casablanca', 'Dakhla', 'El Jadida',
        'Errachidia', 'Essaouira', 'Fès', 'Guelmim', 'Ifrane', 'Kénitra', 'Khémisset', 'Khénifra', 'Khouribga', 'Laâyoune',
        'Larache', 'Marrakech', 'Meknès', 'Mohammedia', 'Nador', 'Ouarzazate', 'Oujda', 'Rabat', 'Safi', 'Salé', 'Settat',
        'Sidi Kacem', 'Tanger', 'Taroudant', 'Taza', 'Témara', 'Tétouan', 'Tiznit',
    ];

    public function name(): string
    {
        return 'Livreur Démo A';
    }

    public function next(string $word): array
    {
        return match ($word) {
            'CREATED' => ['PICKED_UP'],
            'PICKED_UP' => ['IN_TRANSIT'],
            'IN_TRANSIT' => ['OUT_FOR_DELIVERY'],
            'OUT_FOR_DELIVERY' => ['DELIVERED', 'FAILED'],
            'FAILED' => ['OUT_FOR_DELIVERY', 'RETURNED'],
            default => [],
        };
    }

    public function check(#[SensitiveParameter] array $access): void
    {
        $this->access($access);
    }

    public function createParcel(#[SensitiveParameter] array $access, ParcelRequest $parcel): CreatedParcel
    {
        if ($access['key'] !== 'PANNE') {
            $this->access($access);
        }
        $first = DemoParcel::where(['company' => $this->name(), 'reference' => $parcel->reference])->first();

        return $first ? new CreatedParcel($first->tracking_number, $first->word) : $this->remember($access, $parcel, 'DA-'.Str::upper(Str::random(8)));
    }

    public function cancel(#[SensitiveParameter] array $access, string $trackingNumber): void
    {
        $this->access($access);
        $parcel = $this->parcel($trackingNumber);
        if (! in_array($parcel->word, ['CREATED', 'CANCELLED'], true)) {
            throw new ParcelRefused;
        }
        $parcel->update(['word' => 'CANCELLED']);
    }

    public function cities(#[SensitiveParameter] array $access): array
    {
        $this->access($access);

        return array_map(fn ($name) => ['id' => $name, 'name' => $name], self::CITIES);
    }

    public function readUpdates(#[SensitiveParameter] array $access, callable $header, string $body): array
    {
        $time = (string) $header('X-Demo-Time');
        if (! hash_equals(self::sign($access['key'], $time, $body), (string) $header('X-Demo-Signature'))
            || ! ctype_digit($time) || abs(now()->timestamp - (int) $time) > 300) {
            throw new WrongAccess;
        }

        $news = json_decode($body, true);
        foreach (['event', 'parcel', 'reference', 'status', 'time'] as $field) {
            if (! is_string($news[$field] ?? null)) {
                throw new UnexpectedValueException;
            }
        }
        try {
            $at = new DateTimeImmutable($news['time']);
        } catch (Throwable) {
            throw new UnexpectedValueException;
        }

        return [new StatusNews($news['parcel'], self::WORDS[$news['status']] ?? ParcelStatus::Unknown, $news['status'], $at, $news['event'], $news['reference'])];
    }

    /** The company's side: what it sends when a parcel moves. @return array{headers: array<string, string>, body: string} */
    public static function update(#[SensitiveParameter] string $key, DemoParcel $parcel): array
    {
        $time = (string) now()->timestamp;
        $body = (string) json_encode([
            'event' => "{$parcel->tracking_number}-{$parcel->moves}", 'parcel' => $parcel->tracking_number, 'reference' => $parcel->reference,
            'status' => $parcel->word, 'time' => $parcel->moved_at->toIso8601String(),
        ]);

        return ['headers' => ['X-Demo-Time' => $time, 'X-Demo-Signature' => self::sign($key, $time, $body)], 'body' => $body];
    }

    private static function sign(#[SensitiveParameter] string $key, string $time, string $body): string
    {
        return hash_hmac('sha256', "$time.$body", $key);
    }
}
