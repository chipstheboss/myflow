<?php

namespace App\Couriers\Companies;

use App\Couriers\CreatedParcel;
use App\Couriers\Demo\DemoCompany;
use App\Couriers\ParcelRequest;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use App\Exceptions\WrongAccess;
use App\Models\DemoParcel;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Simulated. A key and a customer number, French words, its own city names. It must be asked for news, gives no time with it,
 * cannot cancel, and creates a second parcel if asked twice. It can say whether it has a parcel.
 */
class DemoB extends DemoCompany
{
    protected const FEATURES = [CourierFeature::Check, CourierFeature::Status, CourierFeature::Cities, CourierFeature::Find];

    public const WORDS = [
        'Enregistré' => ParcelStatus::Created, 'Ramassé' => ParcelStatus::PickedUp, 'Au dépôt' => ParcelStatus::InTransit,
        'Chez le livreur' => ParcelStatus::OutForDelivery, 'Remis au client' => ParcelStatus::Delivered,
        'Client absent' => ParcelStatus::DeliveryFailed, 'Rendu au vendeur' => ParcelStatus::Returned,
    ];

    private const CITIES = [
        '101' => 'CASA', '102' => 'RABAT VILLE', '103' => 'TANGER', '104' => 'MARRAKECH', '105' => 'FES', '106' => 'AGADIR',
        '107' => 'SALE', '108' => 'MEKNES', '109' => 'OUJDA', '110' => 'KENITRA', '111' => 'TETOUAN', '112' => 'TEMARA SKHIRAT',
    ];

    public function name(): string
    {
        return 'Livreur Démo B';
    }

    public function fields(): array
    {
        return ['key', 'customer_number'];
    }

    public function askEvery(): int
    {
        return 1;
    }

    public function next(string $word): array
    {
        return match ($word) {
            'Enregistré' => ['Ramassé'],
            'Ramassé' => ['Au dépôt'],
            'Au dépôt' => ['Chez le livreur'],
            'Chez le livreur' => ['Remis au client', 'Client absent'],
            'Client absent' => ['Chez le livreur', 'Rendu au vendeur'],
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

        return $this->remember($access, $parcel, (string) random_int(10_000_000, 99_999_999).Str::upper(Str::random(3)));
    }

    public function status(#[SensitiveParameter] array $access, string $trackingNumber): StatusNews
    {
        $this->access($access);
        $word = $this->parcel($trackingNumber)->word;

        return new StatusNews($trackingNumber, self::WORDS[$word] ?? ParcelStatus::Unknown, $word);
    }

    public function find(#[SensitiveParameter] array $access, string $reference): ?CreatedParcel
    {
        $this->access($access);
        $parcel = DemoParcel::where(['company' => $this->name(), 'reference' => $reference])->first();

        return $parcel === null ? null : new CreatedParcel($parcel->tracking_number, $parcel->word);
    }

    public function cities(#[SensitiveParameter] array $access): array
    {
        $this->access($access);

        return array_map(fn ($id, $name) => ['id' => (string) $id, 'name' => $name], array_keys(self::CITIES), self::CITIES);
    }

    protected function access(#[SensitiveParameter] array $access): void
    {
        if (! preg_match('/^\d{4,}$/D', $access['customer_number'] ?? '')) {
            throw new WrongAccess;
        }
        parent::access($access);
    }
}
