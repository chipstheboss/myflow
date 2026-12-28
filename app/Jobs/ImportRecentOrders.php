<?php

namespace App\Jobs;

use App\Enums\StoreFeature;
use App\Models\Connection;
use App\Services\Incidents;
use App\Services\OrderFlow;
use App\Stores\Stores;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Asks a store for its orders of the last 30 days. The ones already here are left as they are. */
class ImportRecentOrders implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    /** @param bool $start the seller wants their automations to handle these orders */
    public function __construct(public int $sellerId, public int $connectionId, public bool $start) {}

    public function handle(Tenant $tenant, Stores $stores, OrderFlow $flow): void
    {
        $tenant->run($this->sellerId, function () use ($stores, $flow) {
            $connection = Connection::findOrFail($this->connectionId);
            $store = $stores->find($connection->company);
            if (! $connection->hasAccess() || ! $store?->supports(StoreFeature::Import)) {
                return;
            }
            try {
                $orders = $store->recentOrders($connection->credentials, now()->subDays(30));
            } catch (Throwable $e) {
                Log::warning('Orders not imported', ['connection' => $connection->id, 'error' => $e::class]);
                $connection->failed('no_import');

                return;
            }
            Incidents::solved("import:{$connection->id}");
            foreach ($orders as $order) {
                $flow->receive($order, $connection->id, simulated: $store->isSimulated(), imported: true, start: $this->start);
            }
        });
    }
}
