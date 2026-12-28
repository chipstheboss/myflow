<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStep;
use Carbon\CarbonInterface;

/**
 * Five stops, then possibly another ending. It only reads the order's own status and dates,
 * so it looks the same whatever the delivery company.
 */
final class Journey
{
    /** @var array<string, string> each stop and its icon */
    private const STOPS = ['received' => 'inbox', 'confirmed' => 'check', 'shipped' => 'truck', 'out_for_delivery' => 'pin', 'delivered' => 'home'];

    /** @var array<string, string> what each line of the history belongs to. The others belong to the stop where the order was. */
    private const REACHES = [
        'confirmed' => 'confirmed', 'confirmed_by_automation' => 'confirmed', 'confirmed_by_seller' => 'confirmed',
        'picked_up' => 'shipped', 'in_transit' => 'shipped', 'shipped' => 'shipped', 'out_for_delivery' => 'out_for_delivery', 'delivered' => 'delivered',
        'cancelled' => 'cancelled', 'cancelled_by_automation' => 'cancelled', 'cancelled_by_seller' => 'cancelled', 'cancelled_by_store' => 'cancelled',
        'delivery_failed' => 'refused', 'refused' => 'refused', 'returned' => 'returned',
    ];

    public function __construct(private readonly Order $order) {}

    public function ending(): ?string
    {
        return in_array($this->order->status, [OrderStatus::Cancelled, OrderStatus::Refused, OrderStatus::Returned], true) ? $this->order->status->value : null;
    }

    /** @return list<array{key: string, title: string, state: string, icon: ?string, at: ?CarbonInterface}> */
    public function stops(): array
    {
        $order = $this->order;
        $dates = [$order->created_at, $order->confirmed_at, $order->shipped_at, $order->out_for_delivery_at, $order->delivered_at];
        $reached = max(array_keys(array_filter($dates)) + [0]);
        $reached = max($reached, match ($order->status) {
            OrderStatus::Confirmed, OrderStatus::ParcelCreated => 1,
            OrderStatus::Shipped => 2,
            OrderStatus::OutForDelivery => 3,
            OrderStatus::Delivered => 4,
            default => 0,
        });
        $ending = $this->ending();

        $stops = [];
        foreach (array_keys(self::STOPS) as $i => $key) {
            if ($ending !== null && $i > $reached) {
                break;
            }
            $state = match (true) {
                $i > $reached => 'next',
                $i === $reached && $ending === null && $key !== 'delivered' => 'current',
                default => 'done',
            };
            $stops[] = ['key' => $key, 'title' => __("orders.stops.$key"), 'state' => $state, 'icon' => self::STOPS[$key], 'at' => $dates[$i]];
        }
        if ($ending !== null) {
            $stops[] = [
                'key' => $ending, 'title' => __("orders.endings.$ending"), 'state' => $ending === 'refused' ? 'problem' : 'ended',
                'icon' => $order->status->icon(), 'at' => $order->status_changed_at,
            ];
        }

        return $stops;
    }

    /** For one line of a list, where six stops would not fit. @return list<array<string, mixed>> */
    public function shortStops(): array
    {
        $stops = $this->stops();

        return count($stops) <= 5 ? $stops : array_values(array_filter($stops, fn ($stop) => $stop['key'] !== 'out_for_delivery'));
    }

    /**
     * The history, under the stop where each thing happened.
     *
     * @return array<string, list<OrderStep>>
     */
    public function lines(): array
    {
        $shown = array_column($this->stops(), 'key');
        $at = 'received';
        $lines = [];
        foreach ($this->order->steps as $step) {
            $reaches = self::REACHES[$step->type] ?? $at;
            // A failed delivery tried again is no longer an ending: it stays under the stop where it happened.
            if (in_array($reaches, $shown, true)) {
                $at = $reaches;
            }
            $lines[$at][] = $step;
        }

        return $lines;
    }
}
