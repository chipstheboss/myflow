<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionKind;
use App\Models\Connection;
use App\Services\OrderFlow;
use App\Stores\EllectromaStore;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The address decides the seller, and the signature proves the sender. */
class ReceiveOrderController
{
    public function __invoke(Request $request, string $publicId, Tenant $tenant, OrderFlow $flow, EllectromaStore $store): JsonResponse
    {
        $connection = Connection::withoutGlobalScope('seller')
            ->where('public_id', $publicId)->where('kind', ConnectionKind::Ellectroma)->firstOrFail();

        return $tenant->run($connection->seller_id, function () use ($request, $connection, $flow, $store) {
            $time = (string) $request->header('X-MyFlow-Time');
            $expected = hash_hmac('sha256', $time.'.'.$request->getContent(), $connection->credentials['key']);

            if (! hash_equals($expected, (string) $request->header('X-MyFlow-Signature'))) {
                return $this->refuse($connection, 'bad_key', 401);
            }
            if (! ctype_digit($time) || abs(now()->timestamp - (int) $time) > config('myflow.signature_seconds')) {
                return $this->refuse($connection, 'bad_time', 401);
            }

            try {
                $incoming = $store->readOrder($request->json()->all());
            } catch (ValidationException $e) {
                return $this->refuse($connection, 'bad_order', 422, array_keys($e->errors()));
            }

            $order = $flow->receive($incoming, $connection->id);
            $connection->succeeded();

            return response()->json(['number' => $order->number], $order->wasRecentlyCreated ? 201 : 200);
        });
    }

    /** @param list<string> $fields */
    private function refuse(Connection $connection, string $problem, int $status, array $fields = []): JsonResponse
    {
        $connection->failed($problem);

        return response()->json(array_filter(['error' => $problem, 'fields' => $fields]), $status);
    }
}
