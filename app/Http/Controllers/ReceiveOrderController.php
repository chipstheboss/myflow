<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionKind;
use App\Enums\IncidentType;
use App\Enums\StoreFeature;
use App\Exceptions\WrongAccess;
use App\Exceptions\WrongTime;
use App\Models\Connection;
use App\Services\Incidents;
use App\Services\StoreInbox;
use App\Stores\Stores;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/** For every type of store. The address decides the seller, and the type's own signature proves the sender. */
class ReceiveOrderController
{
    public function __invoke(Request $request, string $publicId, Tenant $tenant, Stores $stores, StoreInbox $inbox): JsonResponse
    {
        $connection = Connection::withoutGlobalScope('seller')->where(['public_id' => $publicId, 'kind' => ConnectionKind::Store])->firstOrFail();
        $store = $stores->find($connection->company);
        // Without access details, anybody could sign.
        abort_unless($connection->hasAccess() && $store?->supports(StoreFeature::Receive), 404);
        abort_if(strlen($request->getContent()) > config('stores.max_bytes'), 413);

        return $tenant->run($connection->seller_id, function () use ($request, $connection, $store, $inbox) {
            try {
                $message = $store->read($connection->credentials, $request->header(...), $request->getContent());
            } catch (WrongAccess) {
                return $this->refuse($connection, 'bad_key', 401);
            } catch (WrongTime) {
                return $this->refuse($connection, 'bad_time', 401);
            } catch (ValidationException $e) {
                return $this->refuse($connection, 'bad_order', 422, array_keys($e->errors()));
            }

            try {
                [$order, $created] = $inbox->take($connection, $message);
            } catch (Throwable $e) {
                // Our own problem. The store is told that it failed, and may send it again.
                rescue(fn () => Incidents::connection($connection, IncidentType::Order, 'orders', 'server'), report: false);
                throw $e;
            }
            $connection->succeeded($store->isSimulated());

            // 202: a change kept until its order arrives
            return response()->json(['number' => $order?->number], $order === null ? 202 : ($created ? 201 : 200));
        });
    }

    /** @param list<string> $fields */
    private function refuse(Connection $connection, string $problem, int $status, array $fields = []): JsonResponse
    {
        $connection->failed($problem);

        return response()->json(array_filter(['error' => $problem, 'fields' => $fields]), $status);
    }
}
