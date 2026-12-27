<?php

namespace App\Jobs;

use App\Automations\Alerts;
use App\Couriers\Couriers;
use App\Enums\CourierFeature;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use App\Models\Parcel;
use App\Services\OrderWriter;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The order was cancelled while its parcel was being created. Cancelling twice is harmless, so any failure is tried again. */
class CancelParcel implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public int $sellerId, public int $parcelId) {}

    public function handle(Tenant $tenant, Couriers $couriers, OrderWriter $writer): void
    {
        $tenant->run($this->sellerId, function () use ($couriers, $writer) {
            $parcel = Parcel::with(['connection', 'order'])->findOrFail($this->parcelId);
            if ($parcel->status !== 'created') {
                return;
            }
            $courier = $couriers->find($parcel->company);
            if (! $parcel->connection?->hasAccess() || ! $courier?->supports(CourierFeature::Cancel)) {
                $this->askSeller();

                return;
            }

            try {
                $courier->cancel($parcel->connection->credentials, $parcel->tracking_number);
            } catch (WrongAccess|ParcelRefused) {
                $this->askSeller();

                return;
            }
            if (Parcel::whereKey($parcel->id)->where('status', 'created')->update(['status' => 'cancelled', 'ask_at' => null])) {
                $writer->record($parcel->order, 'parcel_cancelled', 'courier', $courier->isSimulated());
            }
        });
    }

    public function failed(): void
    {
        app(Tenant::class)->run($this->sellerId, $this->askSeller(...));
    }

    private function askSeller(): void
    {
        $parcel = Parcel::with('order')->findOrFail($this->parcelId);
        Alerts::problem($parcel->order, 'parcel_after_cancel', ['company' => app(Couriers::class)->find($parcel->company)?->name() ?? '']);
    }
}
