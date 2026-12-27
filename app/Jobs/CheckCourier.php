<?php

namespace App\Jobs;

use App\Automations\Engine;
use App\Couriers\Couriers;
use App\Enums\CourierFeature;
use App\Exceptions\RateLimited;
use App\Exceptions\WrongAccess;
use App\Models\Connection;
use App\Models\Seller;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Checks the access details and reads the company's cities. Runs when the seller asks, then once a day. */
class CheckCourier implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $sellerId, public int $connectionId, public bool $askedBySeller) {}

    public function handle(Tenant $tenant, Couriers $couriers, Engine $engine): void
    {
        $tenant->run($this->sellerId, function () use ($couriers, $engine) {
            $connection = Connection::findOrFail($this->connectionId);
            $courier = $couriers->find($connection->company);
            if ($courier === null || ! $connection->hasAccess()) {
                return;
            }

            try {
                $courier->supports(CourierFeature::Check) && $courier->check($connection->credentials);
                $cities = $courier->supports(CourierFeature::Cities) ? $courier->cities($connection->credentials) : null;
            } catch (Throwable $e) {
                $problem = match (true) {
                    $e instanceof WrongAccess => 'rejected',
                    $e instanceof RateLimited => 'busy',
                    default => 'unavailable',
                };
                Log::warning('Courier check failed', ['connection' => $connection->id, 'error' => $e::class]);
                // A company resting for a minute during the night is not the seller's problem.
                if ($this->askedBySeller || $problem === 'rejected') {
                    $connection->failed($problem);
                }

                return;
            }

            if (! $connection->succeeded($courier->isSimulated(), $cities)) {
                return;
            }
            Seller::whereKey($this->sellerId)->whereNull('courier')->update(['courier' => $connection->company]);
            $engine->resumeBlocked();
        });
    }
}
