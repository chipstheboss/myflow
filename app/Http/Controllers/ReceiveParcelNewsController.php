<?php

namespace App\Http\Controllers;

use App\Couriers\Couriers;
use App\Enums\ConnectionKind;
use App\Enums\CourierFeature;
use App\Enums\IncidentType;
use App\Exceptions\WrongAccess;
use App\Models\Connection;
use App\Models\Parcel;
use App\Services\Incidents;
use App\Services\ParcelTracker;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UnexpectedValueException;

/** For every company that sends its news. The address decides the seller and the company, and the connector checks the sender. */
class ReceiveParcelNewsController
{
    public function __invoke(Request $request, string $publicId, Tenant $tenant, Couriers $couriers, ParcelTracker $tracker): JsonResponse
    {
        $connection = Connection::withoutGlobalScope('seller')
            ->where('public_id', $publicId)->where('kind', ConnectionKind::Courier)->firstOrFail();
        $courier = $couriers->find($connection->company);
        // Disconnected: without a key, nobody can prove that they are the company.
        abort_unless($connection->hasAccess() && $courier?->supports(CourierFeature::Updates), 404);

        return $tenant->run($connection->seller_id, function () use ($request, $connection, $courier, $tracker) {
            try {
                $all = $courier->readUpdates($connection->credentials, fn (string $name) => $request->header($name), $request->getContent());
            } catch (WrongAccess) {
                Incidents::connection($connection, IncidentType::DeliveryStatus, 'news', 'bad_signature');

                return response()->json(['error' => 'bad_signature'], 401);
            } catch (UnexpectedValueException) {
                Incidents::connection($connection, IncidentType::DeliveryStatus, 'news', 'unreadable');

                return response()->json(['error' => 'unreadable'], 422);
            }

            foreach ($all as $news) {
                $mine = Parcel::where('connection_id', $connection->id);
                $parcel = (clone $mine)->where('tracking_number', $news->trackingNumber)->first()
                    ?? ($news->reference === null ? null : $mine->where('reference', $news->reference)->whereNull('tracking_number')->first());
                if ($parcel === null) {
                    return response()->json(['error' => 'unknown_parcel'], 404);
                }
                if ($parcel->status === 'creating') {
                    // Faster than the answer to our own request. The company sends it again later.
                    return response()->json(['error' => 'not_ready'], 503);
                }
                $tracker->apply($parcel->id, $news);
            }

            Incidents::solved("news:{$connection->id}");

            return response()->json(['received' => count($all)]);
        });
    }
}
