<?php

namespace App\Jobs;

use App\Couriers\Couriers;
use App\Exceptions\RateLimited;
use App\Exceptions\WrongAccess;
use App\Models\Parcel;
use App\Services\Incidents;
use App\Services\ParcelTracker;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Ask a company where a parcel is. If it fails, "couriers:ask" asks again later: asking twice is harmless. */
class AskParcel implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $sellerId, public int $parcelId) {}

    public function handle(Tenant $tenant, Couriers $couriers, ParcelTracker $tracker): void
    {
        $tenant->run($this->sellerId, function () use ($couriers, $tracker) {
            $parcel = Parcel::with(['connection', 'order'])->findOrFail($this->parcelId);
            $connection = $parcel->connection;
            // The rule may have changed since the job was queued.
            if ($parcel->status !== 'created' || ! $connection?->usable() || $connection->paused_until?->isFuture()) {
                return;
            }

            try {
                $news = $couriers->find($parcel->company)->status($connection->credentials, $parcel->tracking_number);
            } catch (WrongAccess) {
                $connection->failed('rejected');

                return;
            } catch (RateLimited $e) {
                $connection->pause($e->seconds);

                return;
            } catch (Throwable $e) {
                Log::warning('No parcel status', ['parcel' => $parcel->id, 'error' => $e::class]);
                Incidents::noNews($parcel);

                return;
            }
            Incidents::solved("parcel_news:{$parcel->id}");
            $tracker->apply($parcel->id, $news);
        });
    }
}
