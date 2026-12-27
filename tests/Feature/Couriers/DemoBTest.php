<?php

namespace Tests\Feature\Couriers;

use App\Enums\ParcelStatus;
use App\Exceptions\WrongAccess;
use App\Models\DemoParcel;
use Tests\Couriers\CourierContract;

class DemoBTest extends CourierContract
{
    protected function code(): string
    {
        return 'demo_b';
    }

    protected function access(): array
    {
        return ['key' => 'fausse-cle-b', 'customer_number' => '4210'];
    }

    protected function failing(string $problem): array
    {
        return ['key' => ['rejected' => 'REFUS', 'busy' => 'LIMITE', 'timeout' => 'PANNE'][$problem], 'customer_number' => '4210'];
    }

    protected function words(): array
    {
        return [
            'Enregistré' => ParcelStatus::Created, 'Ramassé' => ParcelStatus::PickedUp, 'Au dépôt' => ParcelStatus::InTransit,
            'Chez le livreur' => ParcelStatus::OutForDelivery, 'Remis au client' => ParcelStatus::Delivered,
            'Client absent' => ParcelStatus::DeliveryFailed, 'Rendu au vendeur' => ParcelStatus::Returned,
        ];
    }

    protected function say(string $trackingNumber, string $word): void
    {
        DemoParcel::where('tracking_number', $trackingNumber)->update(['word' => $word]);
    }

    public function test_the_customer_number_is_needed(): void
    {
        $this->expectException(WrongAccess::class);
        $this->courier()->check(['key' => 'fausse-cle-b', 'customer_number' => 'abc']);
    }
}
