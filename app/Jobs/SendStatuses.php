<?php

namespace App\Jobs;

use App\Couriers\Couriers;
use App\Exceptions\WrongAccess;
use App\Models\Connection;
use App\Models\Order;
use App\Models\StatusNotice;
use App\Stores\StatusMessage;
use App\Stores\Stores;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells a store what happened to one order, one status after the other. The database knows what is left, so a lost job is harmless. */
class SendStatuses implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Longer than a sleeping store takes to answer, shorter than the queue's "retry_after". */
    public int $timeout = 80;

    public function __construct(public int $sellerId, public int $orderId)
    {
        // Behind the customers' messages: a store may take a minute to answer.
        $this->onQueue('stores');
    }

    public function handle(Tenant $tenant, Stores $stores, Couriers $couriers): void
    {
        $tenant->run($this->sellerId, function () use ($stores, $couriers) {
            $notice = StatusNotice::with(['connection', 'order.parcel'])->where(['order_id' => $this->orderId, 'state' => 'waiting'])->oldest('id')->first();
            if ($notice === null || $notice->next_at->isFuture()) {
                return;
            }
            $connection = $notice->connection;
            $store = $stores->find($connection->company);
            if ($store === null || ! $connection->hasAccess() || ! $store->canSendStatus($connection->credentials)) {
                StatusNotice::where(['order_id' => $this->orderId, 'state' => 'waiting'])->update(['state' => 'dropped']);

                return;
            }
            // It did not answer for another order: leave it alone for a while.
            if ($connection->paused_until?->isFuture()) {
                StatusNotice::whereKey($notice->id)->update(['next_at' => $connection->paused_until]);

                return;
            }
            // Taken by only one job. If this worker stops, the next minute finds it again.
            if (! StatusNotice::whereKey($notice->id)->where(['state' => 'waiting', 'tries' => $notice->tries])->update(['tries' => $notice->tries + 1, 'next_at' => now()->addSeconds(90)])) {
                return;
            }

            try {
                $store->sendStatus($connection->credentials, $this->message($notice, $couriers));
            } catch (Throwable $e) {
                $this->later($notice, $connection, $e);

                return;
            }
            StatusNotice::whereKey($notice->id)->update(['state' => 'sent']);
            $connection->statusSent();
            self::dispatch($this->sellerId, $this->orderId);
        });
    }

    private function message(StatusNotice $notice, Couriers $couriers): StatusMessage
    {
        /** @var Order $order */
        $order = $notice->order;

        return new StatusMessage($notice->public_id, $order->external_id, $order->number, $notice->status, $notice->tracking_number,
            $notice->tracking_number === null ? null : $couriers->find($order->parcel?->company)?->name(), $notice->created_at);
    }

    private function later(StatusNotice $notice, Connection $connection, Throwable $e): void
    {
        Log::warning('Status not sent', ['notice' => $notice->id, 'error' => $e::class]);
        $minutes = config('stores.send_again_after')[$notice->tries] ?? null;
        $refused = $e instanceof WrongAccess;
        StatusNotice::whereKey($notice->id)->update($minutes === null ? ['state' => 'failed'] : ['next_at' => now()->addMinutes($minutes)]);
        // A refusal is about the address or the key. A silence is often a site that restarts: the seller is told after an hour.
        if ($refused || $notice->tries >= 4) {
            $connection->statusNotSent($refused ? 'status_refused' : 'status_silent', $notice->tries + 1);
        }
        if (! $refused && $minutes !== null) {
            $connection->pause(60 * min($minutes, 15));
        }
        // The one after must not wait for this one forever.
        self::dispatch($this->sellerId, $this->orderId)->delay($minutes === null ? null : now()->addMinutes($minutes));
    }
}
