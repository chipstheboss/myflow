<?php

namespace App\Jobs;

use App\Enums\StoreFeature;
use App\Http\Controllers\ReceiveOrderController;
use App\Models\Connection;
use App\Stores\Stores;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;

/** Plays a simulated store: a signed request goes through the same door as a real one, without leaving this server. */
class PlaceTestOrder implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $sellerId, public int $connectionId) {}

    public function handle(Tenant $tenant, Stores $stores): void
    {
        $tenant->run($this->sellerId, function () use ($stores) {
            $connection = Connection::findOrFail($this->connectionId);
            $store = $stores->find($connection->company);
            if (! $connection->hasAccess() || ! $store?->supports(StoreFeature::TestOrder)) {
                return;
            }
            ['headers' => $headers, 'body' => $body] = $store->testOrder($connection->credentials);
            $request = Request::create(route('store.orders', $connection->public_id), 'POST', content: $body);
            $request->headers->add($headers);
            app()->call([app(ReceiveOrderController::class), '__invoke'], ['request' => $request, 'publicId' => $connection->public_id]);
        });
    }
}
