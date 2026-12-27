<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Jobs\RunAutomations;
use App\Models\Automation;
use App\Models\Order;
use App\Stores\IncomingOrder;
use Closure;
use Illuminate\Support\Facades\DB;

/** The only place that creates orders or changes their status. */
class OrderFlow
{
    public function __construct(private Drivers $drivers) {}

    /** Save an order once. Sending it again returns the first one and starts nothing. */
    public function receive(IncomingOrder $incoming, ?int $connectionId): Order
    {
        return DB::transaction(function () use ($incoming, $connectionId) {
            $order = Order::createOrFirst(
                ['connection_id' => $connectionId, 'number' => $incoming->number],
                [
                    'is_test' => $incoming->isTest,
                    'customer_name' => $incoming->customerName,
                    'customer_phone' => $incoming->customerPhone,
                    'city' => $incoming->city,
                    'address' => $incoming->address,
                    'total' => $incoming->total,
                    'items' => $incoming->items,
                    'status' => OrderStatus::Received,
                    'status_changed_at' => now(),
                ],
            );

            if ($order->wasRecentlyCreated) {
                $this->record($order, 'received', 'store', $order->connection_id === null);
                $this->announce($order, 'received');
            }

            return $order;
        });
    }

    public function customerReplied(Order $order, bool $yes): void
    {
        $this->locked($order, function (Order $order) use ($yes) {
            if (! in_array($order->status, [OrderStatus::AwaitingReply, OrderStatus::ToCall], true)) {
                return;
            }

            $this->change($order, $yes ? OrderStatus::Confirmed : OrderStatus::Cancelled);
            $this->record($order, $yes ? 'confirmed' : 'cancelled', 'customer', $order->is_test);
            $this->announce($order, $yes ? 'confirmed' : 'cancelled');
        });
    }

    public function announce(Order $order, string $event): void
    {
        RunAutomations::dispatch($order->seller_id, $order->id, $event)->afterCommit();
    }

    public function runAutomations(Order $order, string $event): void
    {
        // An order from the test screen runs the automation being tested, even if it is still off.
        $automations = Automation::where('test_order_id', $order->id)->get();
        if ($automations->isEmpty() && $order->connection_id !== null) {
            $automations = Automation::where('active', true)->get();
        }

        foreach ($automations as $automation) {
            foreach ($automation->actionsFor($event) as $action) {
                $this->locked($order, fn (Order $order) => $this->act($order, $action));
            }
        }
    }

    private function act(Order $order, string $action): void
    {
        // The status is read again under the lock, so a job that runs twice or late does nothing.
        match (true) {
            $action === 'ask_confirmation' && $order->status === OrderStatus::Received => $this->message($order, 'confirm', 'message_sent', OrderStatus::AwaitingReply),
            $action === 'send_reminder' && $order->status === OrderStatus::AwaitingReply => $this->message($order, 'reminder', 'reminder_sent'),
            $action === 'mark_to_call' && $order->status === OrderStatus::AwaitingReply => $this->markToCall($order),
            $action === 'create_parcel' && $order->status === OrderStatus::Confirmed => $this->createParcel($order),
            default => null,
        };
    }

    private function message(Order $order, string $template, string $step, ?OrderStatus $status = null): void
    {
        if ($order->steps()->where('type', $step)->exists()) {
            return;
        }

        $messenger = $this->drivers->messenger($order);
        $text = __("messages.{$template}", [
            'name' => $order->customer_name,
            'number' => $order->number,
            'total' => $order->amount(),
            'shop' => $order->seller->shop_name,
        ]);
        $messenger->send($order, $text);
        $this->record($order, $step, 'automation', $messenger->isSimulated(), $text);
        if ($status !== null) {
            $this->change($order, $status);
        }
    }

    private function markToCall(Order $order): void
    {
        $this->change($order, OrderStatus::ToCall);
        $this->record($order, 'to_call', 'automation');
    }

    private function createParcel(Order $order): void
    {
        $courier = $this->drivers->courier($order);
        $order->tracking_number = $courier->createParcel($order);
        $this->change($order, OrderStatus::ParcelCreated);
        $this->record($order, 'parcel_created', 'courier', $courier->isSimulated());
    }

    private function change(Order $order, OrderStatus $status): void
    {
        $order->status = $status;
        $order->status_changed_at = now();
        $order->save();
    }

    private function record(Order $order, string $type, string $source, bool $simulated = false, ?string $text = null): void
    {
        $order->steps()->create(compact('type', 'source', 'simulated', 'text'));
    }

    private function locked(Order $order, Closure $work): void
    {
        DB::transaction(fn () => $work(Order::whereKey($order->id)->lockForUpdate()->firstOrFail()));
    }
}
