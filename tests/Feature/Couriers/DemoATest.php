<?php

namespace Tests\Feature\Couriers;

use App\Couriers\Companies\DemoA;
use App\Enums\ParcelStatus;
use App\Exceptions\WrongAccess;
use App\Models\DemoParcel;
use Tests\Couriers\CourierContract;
use UnexpectedValueException;

class DemoATest extends CourierContract
{
    protected function code(): string
    {
        return 'demo_a';
    }

    protected function access(): array
    {
        return ['key' => 'fausse-cle-a'];
    }

    protected function failing(string $problem): array
    {
        return ['key' => ['rejected' => 'REFUS', 'busy' => 'LIMITE', 'timeout' => 'PANNE'][$problem]];
    }

    protected function words(): array
    {
        return [
            'CREATED' => ParcelStatus::Created, 'PICKED_UP' => ParcelStatus::PickedUp, 'IN_TRANSIT' => ParcelStatus::InTransit,
            'OUT_FOR_DELIVERY' => ParcelStatus::OutForDelivery, 'DELIVERED' => ParcelStatus::Delivered,
            'FAILED' => ParcelStatus::DeliveryFailed, 'RETURNED' => ParcelStatus::Returned,
        ];
    }

    protected function sends(string $trackingNumber, string $word): array
    {
        $parcel = DemoParcel::where('tracking_number', $trackingNumber)->sole();
        $parcel->update(['word' => $word, 'moves' => $parcel->moves + 1]);

        return DemoA::update('fausse-cle-a', $parcel);
    }

    public function test_old_signatures_and_unreadable_news_are_refused(): void
    {
        $number = $this->courier()->createParcel($this->access(), $this->request())->trackingNumber;
        ['headers' => $headers, 'body' => $body] = $this->sends($number, 'PICKED_UP');
        $this->travel(6)->minutes();
        try {
            $this->courier()->readUpdates($this->access(), fn ($name) => $headers[$name], $body);
            $this->fail('accepted an old signature');
        } catch (WrongAccess) {
        }

        $time = (string) now()->timestamp;
        $this->expectException(UnexpectedValueException::class);
        $this->courier()->readUpdates($this->access(), fn ($name) => ['X-Demo-Time' => $time, 'X-Demo-Signature' => hash_hmac('sha256', "$time.[]", 'fausse-cle-a')][$name], '[]');
    }
}
