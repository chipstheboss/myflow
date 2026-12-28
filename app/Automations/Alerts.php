<?php

namespace App\Automations;

use App\Enums\OrderStatus;
use App\Models\Alert;
use App\Models\Order;

class Alerts
{
    /** Why a message waits. They disappear when it can leave. */
    public const MESSAGE = ['whatsapp_missing', 'whatsapp_rejected', 'template_waiting', 'template_refused'];

    /** The same alert appears once per order. @return bool whether it is new */
    public static function raise(Order $order, string $key, string $text): bool
    {
        // The guided setup shows its own test: only its alerts stay out of the home page.
        return Alert::createOrFirst(['order_id' => $order->id, 'key' => $key], ['text' => $text, 'is_test' => $order->connection_id === null])->wasRecentlyCreated;
    }

    /** @param array<string, string> $words */
    public static function problem(Order $order, string $problem, array $words = []): void
    {
        self::raise($order, "problem:$problem", __("alerts.$problem", ['number' => $order->number, ...$words]));
    }

    /**
     * What an order waits for, or what failed again. It comes back even if the seller had ticked it.
     *
     * @param  array<string, string>  $words
     */
    public static function waiting(Order $order, string $problem, array $words = []): void
    {
        self::problem($order, $problem, $words);
        Alert::where(['order_id' => $order->id, 'key' => "problem:$problem"])->update(['done_at' => null]);
    }

    /**
     * The seller has just decided about this order themselves. What it waited for, or asked them to do, is behind them.
     * A parcel that may exist somewhere is not.
     */
    public static function handledBySeller(Order $order): void
    {
        Alert::where('order_id', $order->id)->whereNull('done_at')
            ->where(fn ($query) => $query->where('key', 'like', 'text:%')->orWhere('key', 'like', 'wrote:%')->orWhereIn('key', array_map(
                fn ($problem) => "problem:$problem",
                $order->status === OrderStatus::Cancelled ? [...self::MESSAGE, 'call_asked', 'change_asked', 'message_undelivered', 'phone_unclear', 'city_unclear', 'other_currency', 'store_change_late', 'store_cancel_late', 'not_confirmed', 'address_incomplete', 'city_unknown', 'courier_missing', 'courier_rejected', 'message_failed'] : ['call_asked', 'change_asked', 'message_undelivered'],
            )))->update(['done_at' => now()]);
    }

    /** @param list<string> $problems */
    public static function solved(Order $order, array $problems): void
    {
        Alert::where('order_id', $order->id)->whereIn('key', array_map(fn ($problem) => "problem:$problem", $problems))
            ->whereNull('done_at')->update(['done_at' => now()]);
    }
}
