<?php

namespace App\Services;

use App\Automations\Alerts;
use App\Automations\Definition;
use App\Automations\Engine;
use App\Couriers\Couriers;
use App\Couriers\StatusNews;
use App\Couriers\TestCourier;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Jobs\CancelParcel;
use App\Models\AutomationVersion;
use App\Models\Order;
use App\Models\Parcel;
use App\Stores\IncomingOrder;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/** What the store, the customer, the seller and the courier do to an order. Automations react to it in the Engine. */
class OrderFlow
{
    public function __construct(private OrderWriter $writer, private Engine $engine) {}

    /** Save an order once. Sending it again returns the first one and starts nothing. */
    public function receive(IncomingOrder $incoming, ?int $connectionId, ?AutomationVersion $tested = null): Order
    {
        return DB::transaction(function () use ($incoming, $connectionId, $tested) {
            $order = Order::createOrFirst(
                ['connection_id' => $connectionId, 'number' => $incoming->number],
                [
                    'is_test' => $incoming->isTest,
                    'test_version_id' => $tested?->id,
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
                $this->writer->record($order, 'received', 'store', $order->connection_id === null);
                $this->engine->emit($order, OrderEventType::Received);
            }

            return $order;
        });
    }

    /** A fake order that runs only this version. It is brought to the moment just before the automation starts. */
    public function startTest(IncomingOrder $incoming, AutomationVersion $version): Order
    {
        abort_unless($incoming->isTest, 403);

        return DB::transaction(function () use ($incoming, $version) {
            $order = $this->receive($incoming, null, $version);
            $event = (new Definition($version->definition))->event();

            if (in_array($event, [OrderEventType::CustomerConfirmed, OrderEventType::CustomerCancelled, OrderEventType::NoAnswer], true)) {
                $order->asked_at = now();
                $this->writer->change($order, OrderStatus::AwaitingReply);
            } elseif ($event->isAfterParcel()) {
                $this->writer->change($order, OrderStatus::Confirmed);
            }

            $before = match ($event) {
                OrderEventType::OutForDelivery => [ParcelStatus::PickedUp],
                OrderEventType::Delivered, OrderEventType::DeliveryFailed => [ParcelStatus::PickedUp, ParcelStatus::OutForDelivery],
                OrderEventType::ParcelReturned => [ParcelStatus::PickedUp, ParcelStatus::OutForDelivery, ParcelStatus::DeliveryFailed],
                default => null,
            };
            if ($before !== null) {
                $this->createTestParcel($order);
                array_map(fn (ParcelStatus $status) => $this->moveTestParcel($order, $status), $before);
            }

            return $order->refresh();
        });
    }

    /** For an automation that starts once the parcel exists. No company is involved. */
    public function createTestParcel(Order $order): bool
    {
        abort_unless($order->isTrial(), 403);

        return $this->locked($order, function (Order $order) {
            if ($order->status !== OrderStatus::Confirmed || $order->parcel !== null) {
                return false;
            }
            $parcel = Parcel::create(['order_id' => $order->id, 'company' => TestCourier::CODE, 'status' => 'creating', 'reference' => "MF-{$order->id}"]);
            app(ParcelTracker::class)->created($parcel, TestCourier::trackingNumber($parcel->reference), null);
            $this->parcelCreated($order, $parcel, app(TestCourier::class)->name(), true);

            return true;
        });
    }

    /** Through the same door as a real company's news. */
    public function moveTestParcel(Order $order, ParcelStatus $status): bool
    {
        abort_unless($order->isTrial(), 403);
        $parcel = Parcel::where(['order_id' => $order->id, 'company' => TestCourier::CODE])->firstOrFail();

        return app(ParcelTracker::class)->apply($parcel->id, new StatusNews($parcel->tracking_number, $status, __("couriers.status.{$status->value}")));
    }

    public function customerReplied(Order $order, bool $yes): bool
    {
        return $this->locked($order, function (Order $order) use ($yes) {
            if (! in_array($order->status, [OrderStatus::AwaitingReply, OrderStatus::ToCall], true)) {
                return false;
            }

            $this->writer->change($order, $yes ? OrderStatus::Confirmed : OrderStatus::Cancelled);
            $this->writer->record($order, $yes ? 'confirmed' : 'cancelled', 'customer', $order->is_test);
            Alerts::solved($order, ['call_asked']);
            $this->engine->settle($order);
            $this->engine->emit($order, $yes ? OrderEventType::CustomerConfirmed : OrderEventType::CustomerCancelled);

            return true;
        });
    }

    /** The third button. Nothing is decided: reminders stop, and the customer can still say yes or no. */
    public function customerAskedForCall(Order $order): bool
    {
        return $this->locked($order, function (Order $order) {
            if ($order->callback_at !== null || ! in_array($order->status, [OrderStatus::AwaitingReply, OrderStatus::ToCall], true)) {
                return false;
            }

            $order->callback_at = now();
            $order->save();
            $this->writer->change($order, OrderStatus::ToCall);
            $this->writer->record($order, 'call_asked', 'customer', $order->is_test);
            Alerts::problem($order, 'call_asked');
            $this->engine->settle($order);

            return true;
        });
    }

    /** Cancelled by the seller, so the customer's "cancelled" event does not start. */
    public function cancel(Order $order): bool
    {
        return $this->locked($order, function (Order $order) {
            if (! $this->writer->change($order, OrderStatus::Cancelled)) {
                return false;
            }
            $this->writer->record($order, 'cancelled_by_seller', 'seller');
            Alerts::handledBySeller($order);
            // Nobody will finish looking for this parcel, so the seller must know that it may exist.
            if (Parcel::where(['order_id' => $order->id, 'status' => 'checking'])->update(['status' => 'uncertain'])) {
                Alerts::waiting($order, 'parcel_uncertain', ['company' => app(Couriers::class)->find($order->parcel->company)?->name() ?? '']);
            }
            $this->engine->settle($order);

            return true;
        });
    }

    /** The customer said yes to the seller, for example by phone. For the automations, it is the same yes. */
    public function confirm(Order $order): bool
    {
        return $this->locked($order, function (Order $order) {
            if (! $this->writer->change($order, OrderStatus::Confirmed)) {
                return false;
            }
            $this->writer->record($order, 'confirmed_by_seller', 'seller');
            Alerts::handledBySeller($order);
            $this->engine->settle($order);
            $this->engine->emit($order, OrderEventType::CustomerConfirmed);

            return true;
        });
    }

    /** The money of a delivered order reached the seller, or they pressed by mistake. */
    public function markPaid(Order $order, bool $paid): bool
    {
        return $this->locked($order, function (Order $order) use ($paid) {
            if ($order->status !== OrderStatus::Delivered || ($order->paid_at !== null) === $paid) {
                return false;
            }
            $order->paid_at = $paid ? now() : null;
            $order->save();
            $this->writer->record($order, $paid ? 'paid' : 'unpaid', 'seller');

            return true;
        });
    }

    /** The parcel exists, just now or found later. Call it with the order locked, in the transaction that saves the parcel. */
    public function parcelCreated(Order $order, Parcel $parcel, string $company, bool $simulated): void
    {
        $order->tracking_number = $parcel->tracking_number;
        $order->save();
        if ($this->writer->change($order, OrderStatus::ParcelCreated)) {
            $this->writer->record($order, 'parcel_created', 'courier', $simulated, detail: $company);
            $this->engine->emit($order, OrderEventType::ParcelCreated);
        } else {
            // Cancelled during the call.
            CancelParcel::dispatch($order->seller_id, $parcel->id)->afterCommit();
        }
    }

    /** News from the courier, through ParcelTracker. Late or repeated news never moves an order backwards and starts nothing. */
    public function courierUpdated(Order $order, ParcelStatus $news, ?string $original = null, bool $simulated = true, ?DateTimeInterface $at = null): bool
    {
        return $this->locked($order, function (Order $order) use ($news, $original, $simulated, $at) {
            $status = $news->orderStatus();
            // Between two depots, or back to one after a failed delivery: worth a line, not a new status.
            $sameStatus = $status === $order->status || ($status === OrderStatus::Shipped && $order->status === OrderStatus::Refused);
            if ($status !== null && ! $sameStatus && ! $this->writer->change($order, $status, $at)) {
                return false;
            }
            $this->writer->record($order, $status === null ? 'courier_news' : $news->value, 'courier', $simulated, detail: $original);

            $event = $sameStatus ? null : match ($news) {
                ParcelStatus::OutForDelivery => OrderEventType::OutForDelivery,
                ParcelStatus::Delivered => OrderEventType::Delivered,
                ParcelStatus::DeliveryFailed => OrderEventType::DeliveryFailed,
                ParcelStatus::Returned => OrderEventType::ParcelReturned,
                default => null,
            };
            if ($event !== null) {
                $this->engine->emit($order, $event);
            }

            return true;
        });
    }

    private function locked(Order $order, Closure $work): bool
    {
        return DB::transaction(fn () => $work(Order::whereKey($order->id)->lockForUpdate()->firstOrFail()));
    }
}
