<?php

namespace App\Services;

use App\Automations\Alerts;
use App\Couriers\Couriers;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\ParcelUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only place that changes where a parcel is, whether the company told us or was asked. */
class ParcelTracker
{
    /** Nobody knows yet, we are looking, or the seller looked and did not see it. */
    private const MAY_EXIST = ['uncertain', 'checking', 'retry'];

    public function __construct(private OrderFlow $flow, private Couriers $couriers) {}

    /** @return bool whether it changed something: repeated and late news does not */
    public function apply(int $parcelId, StatusNews $news): bool
    {
        return DB::transaction(function () use ($parcelId, $news) {
            $order = Order::whereKey(Parcel::findOrFail($parcelId)->order_id)->lockForUpdate()->firstOrFail();
            $parcel = Parcel::findOrFail($parcelId);

            // After a timeout, this news is the proof that the first parcel exists.
            if (in_array($parcel->status, self::MAY_EXIST, true)) {
                $this->found($order, $parcel, $news->trackingNumber);
            }
            if (! in_array($parcel->status, ['created', 'cancelled'], true)) {
                return false;
            }

            $original = Str::limit($news->original, 100, '');
            $at = $news->at === null ? null : now()->min($news->at);
            $repeated = $original === $parcel->original_status;
            if ($repeated && $news->id === null && $at === null) {
                return false;
            }

            $late = ($at !== null && $parcel->news_at !== null && $at->lt($parcel->news_at)) || ! $parcel->delivery_status->canBecome($news->status);
            $update = ParcelUpdate::createOrFirst(
                ['parcel_id' => $parcel->id, 'key' => match (true) {
                    $news->id !== null => 'id:'.hash('sha256', $news->id),
                    $at !== null => 'at:'.hash('sha256', $original.'|'.$at->getTimestamp()),
                    // Nothing identifies it, but it differs from the current status and the order is locked.
                    default => 'new:'.Str::ulid(),
                }],
                ['status' => $news->status, 'original_status' => $original, 'happened_at' => $at, 'applied' => ! $late && ! $repeated],
            );
            if (! $update->wasRecentlyCreated || ! $update->applied) {
                return false;
            }

            $parcel->fill(['original_status' => $original, 'news_at' => $at ?? now()]);
            if ($news->status !== ParcelStatus::Unknown) {
                $parcel->delivery_status = $news->status;
            }
            $parcel->ask_at = $this->nextQuestion($parcel);
            $parcel->save();
            $this->flow->courierUpdated($order, $news->status, $original, $this->couriers->find($parcel->company)?->isSimulated() ?? false, $at);

            return true;
        });
    }

    /** The seller found the parcel in their account at the company. */
    public function foundBySeller(Order $order, string $trackingNumber): bool
    {
        return DB::transaction(function () use ($order, $trackingNumber) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $parcel = Parcel::where('order_id', $order->id)->first();
            if ($parcel?->status !== 'uncertain') {
                return false;
            }
            $this->found($order, $parcel, $trackingNumber);

            return true;
        });
    }

    /** Save a new parcel's number. The order is already locked. */
    public function created(Parcel $parcel, string $trackingNumber, ?string $original): void
    {
        $parcel->fill(['status' => 'created', 'tracking_number' => $trackingNumber, 'original_status' => $original, 'delivery_status' => ParcelStatus::Created]);
        $parcel->ask_at = $this->nextQuestion($parcel);
        $parcel->save();
    }

    public function nextQuestion(Parcel $parcel): ?\DateTimeInterface
    {
        $courier = $this->couriers->find($parcel->company);

        return match (true) {
            ! $courier?->supports(CourierFeature::Status), $parcel->delivery_status === ParcelStatus::Returned => null,
            // It can still come back, but rarely.
            $parcel->delivery_status === ParcelStatus::Delivered => now()->diffInDays($parcel->news_at, true) < 7 ? now()->addDay() : null,
            default => now()->addMinutes($courier->askEvery()),
        };
    }

    private function found(Order $order, Parcel $parcel, string $trackingNumber): void
    {
        $courier = $this->couriers->find($parcel->company);
        $this->created($parcel, $trackingNumber, null);
        $this->flow->parcelCreated($order, $parcel, (string) $courier?->name(), $courier?->isSimulated() ?? false);
        Alerts::solved($order, ['parcel_uncertain', 'parcel_failed']);
    }
}
