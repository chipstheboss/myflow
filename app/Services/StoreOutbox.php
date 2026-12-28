<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\StoreFeature;
use App\Jobs\SendStatuses;
use App\Models\Connection;
use App\Models\Order;
use App\Models\StatusNotice;
use App\Stores\Stores;

/** What stores must be told. Written in the transaction that changes the order, so that nothing is forgotten or invented. */
class StoreOutbox
{
    /** Before a decision, the store has nothing to know. */
    private const SILENT = [OrderStatus::Received, OrderStatus::AwaitingReply, OrderStatus::ToCall];

    public function __construct(private Stores $stores) {}

    public function changed(Order $order): void
    {
        if ($order->connection_id === null || $order->isTrial() || in_array($order->status, self::SILENT, true)) {
            return;
        }
        $connection = Connection::find($order->connection_id);
        $store = $this->stores->find($connection?->company);
        // A test order never reaches a real store.
        if ($store === null || ! $connection->hasAccess() || ($order->is_test && ! $store->isSimulated()) || ! $store->canSendStatus($connection->credentials)
            || ($order->status === OrderStatus::ParcelCreated && ! $store->supports(StoreFeature::SendTracking))) {
            return;
        }

        StatusNotice::create([
            'connection_id' => $connection->id, 'order_id' => $order->id, 'status' => $order->status, 'next_at' => now(),
            'tracking_number' => $store->supports(StoreFeature::SendTracking) ? $order->tracking_number : null,
        ]);
        SendStatuses::dispatch($order->seller_id, $order->id)->afterCommit();
    }

    /** Whether the store only repeats what we told it. */
    public function isEcho(Order $order, ?OrderStatus $status, ?string $cause): bool
    {
        return ($cause !== null || $status !== null) && StatusNotice::where('order_id', $order->id)
            ->where(fn ($query) => $query->when($cause !== null, fn ($query) => $query->orWhere('public_id', $cause))
                ->when($status !== null, fn ($query) => $query->orWhere('status', $status)))->exists();
    }

    /** The seller corrected the address: what failed is tried again. */
    public function sendAgain(Connection $connection): void
    {
        StatusNotice::where('connection_id', $connection->id)->where('state', 'failed')->where('created_at', '>', now()->subWeek())->update(['state' => 'waiting', 'tries' => 0]);
        $waiting = StatusNotice::where(['connection_id' => $connection->id, 'state' => 'waiting']);
        (clone $waiting)->update(['next_at' => now()]);
        $waiting->distinct()->pluck('order_id')->each(fn (int $order) => SendStatuses::dispatch($connection->seller_id, $order));
    }
}
