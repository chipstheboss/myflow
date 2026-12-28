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
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Stores\IncomingOrder;
use App\Stores\OrderChange;
use App\Support\Cities;
use App\Support\Phone;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What the store, the customer, the seller and the courier do to an order. Automations react to it in the Engine. */
class OrderFlow
{
    public function __construct(private OrderWriter $writer, private Engine $engine) {}

    /**
     * Save an order once. Sending it again returns the first one and starts nothing.
     *
     * @param  bool  $imported  it was placed before MyFlow knew it
     * @param  bool  $start  false: automations leave it alone, until the seller decides otherwise
     */
    public function receive(IncomingOrder $incoming, ?int $connectionId, ?AutomationVersion $tested = null, bool $simulated = false, bool $imported = false, bool $start = true): Order
    {
        return DB::transaction(function () use ($incoming, $connectionId, $tested, $simulated, $imported, $start) {
            $order = Order::createOrFirst(
                ['connection_id' => $connectionId, 'external_id' => $incoming->id],
                [
                    'number' => $incoming->number,
                    // A simulated store only has fake customers.
                    'is_test' => $incoming->isTest || $simulated,
                    'currency' => $incoming->currency,
                    'payment_method' => $incoming->payment,
                    'ordered_at' => $incoming->date,
                    'automated' => $start,
                    // An old order keeps its place in the lists and the figures.
                    ...($imported && $incoming->date !== null ? ['created_at' => now()->min($incoming->date)] : []),
                    'test_version_id' => $tested?->id,
                    'customer_name' => $incoming->customerName,
                    'customer_phone' => Phone::clean($incoming->customerPhone) ?? $incoming->customerPhone,
                    'city' => trim($incoming->city),
                    'address' => $incoming->address,
                    'total' => $incoming->total,
                    'items' => $incoming->items,
                    'status' => OrderStatus::Received,
                    'status_changed_at' => now(),
                ],
            );

            if ($order->wasRecentlyCreated) {
                $this->writer->record($order, 'received', 'store', $order->connection_id === null);
                if ($connectionId !== null) {
                    $this->recogniseCity($order);
                    $this->checkContact($order);
                }
                if ($start) {
                    $this->engine->emit($order, OrderEventType::Received);
                }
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

    /** The seller wants their automations to handle an imported order after all. */
    public function automate(Order $order): bool
    {
        return $this->locked($order, function (Order $order) {
            if ($order->automated) {
                return false;
            }
            $order->automated = true;
            $order->save();
            if ($order->status === OrderStatus::Received) {
                $this->engine->emit($order, OrderEventType::Received);
            }

            return true;
        });
    }

    /**
     * The store corrected or cancelled its order. Older news, and our own status coming back, change nothing.
     * Once a parcel exists, only the seller can decide what to do.
     */
    public function storeChanged(Order $order, OrderChange $change, DateTimeInterface $at): bool
    {
        return $this->locked($order, function (Order $order) use ($change, $at) {
            if ($order->store_changed_at?->gt($at) || app(StoreOutbox::class)->isEcho($order, null, $change->cause)) {
                return false;
            }
            $order->store_changed_at = $at;
            // The store often repeats the whole order: only what is new counts. Something unclear never replaces something clear.
            $phone = $change->phone === null ? null : (Phone::clean($change->phone) ?? (Phone::clean($order->customer_phone) === null ? $change->phone : null));
            $city = $change->city === null ? null : (Cities::recognise($change->city) ?? ($order->city_unclear ? trim($change->city) : null));
            $new = array_filter(['customer_name' => $change->name, 'customer_phone' => $phone, 'city' => $city, 'address' => $change->address], fn (?string $value, string $field) => $value !== null && trim($value) !== '' && $value !== $order->$field, ARRAY_FILTER_USE_BOTH);
            $cancel = $change->status === OrderStatus::Cancelled && $order->status !== OrderStatus::Cancelled
                && ! app(StoreOutbox::class)->isEcho($order, $change->status, null);
            if ($new === [] && ! $cancel) {
                $order->save();

                return false;
            }
            if (Parcel::where('order_id', $order->id)->exists()) {
                $order->save();
                $this->writer->record($order, 'store_change_late', 'store');
                Alerts::waiting($order, $cancel ? 'store_cancel_late' : 'store_change_late');

                return false;
            }

            $order->fill($new)->save();
            if ($new !== []) {
                $this->writer->record($order, 'changed_by_store', 'store');
                $this->contactChanged($order, isset($new['city']));
            }
            if ($cancel && $this->writer->change($order, OrderStatus::Cancelled, tellStore: false)) {
                $this->writer->record($order, 'cancelled_by_store', 'store');
                Alerts::handledBySeller($order);
                $this->engine->settle($order);
            }

            return true;
        });
    }

    /** The seller corrected the customer, before any parcel. What they wrote is right, even a city we do not know. */
    public function correct(Order $order, string $name, string $phone, string $city, string $address): bool
    {
        return $this->locked($order, function (Order $order) use ($name, $phone, $city, $address) {
            if (Parcel::where('order_id', $order->id)->exists() || $order->status === OrderStatus::Cancelled) {
                return false;
            }
            $order->fill([
                'customer_name' => $name, 'customer_phone' => Phone::clean($phone) ?? $phone, 'address' => $address,
                'city' => Cities::recognise($city) ?? $city, 'city_unclear' => false,
            ])->save();
            $this->writer->record($order, 'corrected', 'seller');
            $this->contactChanged($order, false);

            return true;
        });
    }

    private function contactChanged(Order $order, bool $city): void
    {
        if ($city) {
            $this->recogniseCity($order);
        }
        $this->checkContact($order);
        $this->engine->resumeBlocked($order);
    }

    private function recogniseCity(Order $order): void
    {
        $known = Cities::recognise($order->city);
        $order->fill(['city' => $known ?? $order->city, 'city_unclear' => $known === null])->save();
    }

    /** What is not clear waits for the seller in "À traiter": nothing is guessed. */
    private function checkContact(Order $order): void
    {
        foreach (['phone_unclear' => Phone::clean($order->customer_phone) === null, 'city_unclear' => $order->city_unclear] as $problem => $unclear) {
            $unclear ? Alerts::waiting($order, $problem) : Alerts::solved($order, [$problem]);
        }
    }

    public function customerReplied(Order $order, bool $yes): bool
    {
        return $this->locked($order, function (Order $order) use ($yes) {
            if (! in_array($order->status, [OrderStatus::AwaitingReply, OrderStatus::ToCall], true)) {
                return false;
            }

            $this->writer->change($order, $yes ? OrderStatus::Confirmed : OrderStatus::Cancelled);
            $this->writer->record($order, $yes ? 'confirmed' : 'cancelled', 'customer', $order->is_test);
            Alerts::solved($order, ['call_asked', 'change_asked']);
            $this->engine->settle($order);
            $this->engine->emit($order, $yes ? OrderEventType::CustomerConfirmed : OrderEventType::CustomerCancelled);

            return true;
        });
    }

    /** @param string $button a key of Definition::buttons() */
    public function customerPressed(Order $order, string $button): bool
    {
        return match ($button) {
            'yes', 'no' => $this->customerReplied($order, $button === 'yes'),
            'change' => $this->customerAskedForChange($order),
            'call' => $this->customerAskedForCall($order),
        };
    }

    /** Whether this answer is the one the order already has: pressed twice, or repeated by WhatsApp. */
    public function alreadyDone(Order $order, string $button): bool
    {
        return match ($button) {
            'yes' => $order->confirmed_at !== null && $order->status !== OrderStatus::Cancelled,
            'no' => $order->status === OrderStatus::Cancelled,
            'change' => $order->steps()->where('type', 'change_asked')->exists(),
            'call' => $order->steps()->where('type', 'call_asked')->exists(),
        };
    }

    /** Nothing is decided: reminders stop, and the customer can still say yes or no. */
    public function customerAskedForCall(Order $order): bool
    {
        return $this->customerWaitsForSeller($order, 'call_asked');
    }

    /** The customer wants the order, but not this product. The seller agrees with them, then corrects the order. */
    public function customerAskedForChange(Order $order): bool
    {
        return $this->customerWaitsForSeller($order, 'change_asked');
    }

    /** An answer that no button gives. Nobody guesses what it means. */
    public function customerWrote(Order $order, string $text, string $id): bool
    {
        return $this->locked($order, function (Order $order) use ($text, $id) {
            $text = Str::limit(Str::squish($text), 300);
            $new = Alerts::raise($order, 'wrote:'.substr(hash('sha256', $id), 0, 40), $text === ''
                ? __('alerts.customer_sent_file', ['number' => $order->number]) : __('alerts.customer_wrote', ['number' => $order->number, 'text' => $text]));
            $new && $this->writer->record($order, 'customer_wrote', 'customer', detail: $text === '' ? null : Str::limit($text, 90, '…'));

            return $new;
        });
    }

    /** WhatsApp accepted it, then could not give it to the customer. */
    public function messageNotDelivered(Message $message): bool
    {
        return $this->locked($message->order, function (Order $order) use ($message) {
            if (! Message::whereKey($message->id)->whereIn('status', ['sent', 'uncertain'])->update(['status' => 'failed'])) {
                return false;
            }
            $this->writer->record($order, 'message_undelivered', 'automation');
            Alerts::problem($order, 'message_undelivered');
            // They will never answer a question they did not receive.
            $order->status === OrderStatus::AwaitingReply && $this->writer->change($order, OrderStatus::ToCall);

            return true;
        });
    }

    /** What the customer chose instead, agreed with the seller, before any parcel. */
    public function changeProduct(Order $order, string $product, int $quantity, string $total): bool
    {
        return $this->locked($order, function (Order $order) use ($product, $quantity, $total) {
            if (Parcel::where('order_id', $order->id)->exists() || ! $order->isCash() || in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Delivered, OrderStatus::Returned], true)) {
                return false;
            }
            $order->fill(['items' => [['name' => $product, 'quantity' => $quantity, 'unit_price' => number_format((float) $total / $quantity, 2, '.', '')]], 'total' => $total])->save();
            $this->writer->record($order, 'product_changed', 'seller');

            return true;
        });
    }

    private function customerWaitsForSeller(Order $order, string $asked): bool
    {
        return $this->locked($order, function (Order $order) use ($asked) {
            if (! in_array($order->status, [OrderStatus::AwaitingReply, OrderStatus::ToCall], true) || $order->steps()->where('type', $asked)->exists()) {
                return false;
            }

            $order->callback_at ??= now();
            $order->save();
            $this->writer->change($order, OrderStatus::ToCall);
            $this->writer->record($order, $asked, 'customer', $order->is_test);
            Alerts::problem($order, $asked);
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
            if ($order->status !== OrderStatus::Delivered || ! $order->isCash() || ($order->paid_at !== null) === $paid) {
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
        Incidents::parcelExists($order);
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
