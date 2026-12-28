<?php

namespace App\Services;

use App\Models\Connection;
use App\Models\Order;
use App\Models\StoreDelivery;
use App\Stores\OrderChange;
use App\Stores\StoreMessage;
use App\Stores\Stores;
use Illuminate\Support\Facades\DB;

/** Everything a store sends goes through here, whatever its type: once each, and in any sequence. */
class StoreInbox
{
    public function __construct(private OrderFlow $flow, private Stores $stores) {}

    /** @return array{?Order, bool} the order, or null if it has not arrived yet, and whether this request created it */
    public function take(Connection $connection, StoreMessage $message): array
    {
        return DB::transaction(function () use ($connection, $message) {
            // The order and a change to it can arrive at the same instant: one waits for the other.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["store:{$connection->id}:{$message->orderId}"]);
            $delivery = StoreDelivery::createOrFirst(
                ['connection_id' => $connection->id, 'key' => hash('sha256', $message->id)],
                ['external_id' => $message->orderId, 'happened_at' => $message->at],
            );
            $order = Order::where(['connection_id' => $connection->id, 'external_id' => $message->orderId])->first();
            if (! $delivery->wasRecentlyCreated) {
                return [$order, false];
            }

            if ($message->order !== null) {
                if ($order !== null) {
                    return [$order, false];
                }
                $order = $this->flow->receive($message->order, $connection->id, simulated: $this->stores->find($connection->company)?->isSimulated() ?? false);
                $early = StoreDelivery::where(['connection_id' => $connection->id, 'external_id' => $message->orderId])
                    ->whereNotNull('waiting')->oldest('happened_at')->oldest('id')->get();
                foreach ($early as $change) {
                    $this->flow->storeChanged($order, OrderChange::fromArray($change->waiting), $change->happened_at);
                    $change->update(['waiting' => null]);
                }

                return [$order->refresh(), true];
            }

            $order === null
                ? $delivery->update(['waiting' => $message->change->toArray()])
                : $this->flow->storeChanged($order, $message->change, $message->at);

            return [$order, false];
        });
    }
}
