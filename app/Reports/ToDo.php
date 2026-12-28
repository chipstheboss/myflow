<?php

namespace App\Reports;

use App\Automations\Alerts;
use App\Couriers\Couriers;
use App\Enums\OrderStatus;
use App\Models\Alert;
use App\Models\Connection;
use App\Models\Order;
use App\Stores\Stores;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** What needs the seller now. Orders come from their status, and the rest from the alerts that are still open. */
final class ToDo
{
    private const SHOWN = 3;

    /** A customer who has not answered for this long is shown. It changes nothing for the order. */
    public const WAITING_HOURS = 24;

    /** @var array<string, list<string>> */
    private const ALERTS = [
        'contact' => ['phone_unclear', 'city_unclear'],
        'store' => ['store_cancel_late', 'store_change_late'],
        'city' => ['city_unknown'],
        'message' => ['message_uncertain', 'message_failed', 'message_limit', 'step_failed', 'message_undelivered', ...Alerts::MESSAGE],
        'parcel' => ['parcel_uncertain', 'parcel_failed', 'parcel_refused', 'parcel_after_cancel', 'not_confirmed', 'address_incomplete', 'other_currency'],
        'company' => ['courier_rejected', 'courier_missing'],
    ];

    /** They disappear alone once solved, so the seller has nothing to tick. */
    private const SOLVED_ALONE = ['phone_unclear', 'city_unclear', 'city_unknown', 'courier_rejected', 'courier_missing', ...Alerts::MESSAGE];

    /** @return Collection<int, Connection> */
    public static function connections(): Collection
    {
        return Connection::where(fn ($query) => $query->whereNotNull('problem')->orWhereNotNull('send_problem'))->whereIn('company', [...Stores::codes(), ...Couriers::codes(), 'whatsapp'])->oldest('id')->get();
    }

    /**
     * @return array<string, array{total: int, more: ?string, items: list<array{order: Order, texts: list<string>, link: ?array{string, string}, alert: ?int}>}>
     */
    public static function groups(): array
    {
        $groups = [];
        $listed = [];
        foreach (['no_answer' => OrderStatus::ToCall, 'waiting' => OrderStatus::AwaitingReply, 'delivery' => OrderStatus::Refused] as $group => $status) {
            $orders = Order::fromStore()->where('status', $status)
                ->when($group === 'waiting', fn ($query) => $query->where('status_changed_at', '<=', now()->subHours(self::WAITING_HOURS)));
            $total = (clone $orders)->count();
            $items = $orders->with(['alerts' => fn ($query) => $query->whereNull('done_at')->where(fn ($query) => $query->where('key', 'like', 'text:%')->orWhere('key', 'like', 'wrote:%')->orWhere('key', 'problem:change_asked'))])
                ->oldest('status_changed_at')->oldest('id')->limit(self::SHOWN)->get();
            $listed = [...$listed, ...$items->modelKeys()];
            $groups[$group] = ['total' => $total, 'more' => $total > self::SHOWN ? route('orders', ['statut' => $status->value]) : null, 'items' => $items->map(fn (Order $order) => [
                'order' => $order, 'link' => null, 'alert' => null,
                'texts' => [
                    __('todo.text.'.match (true) {
                        $group !== 'no_answer' || $order->callback_at === null => $group,
                        $order->alerts->contains('key', 'problem:change_asked') => 'change',
                        default => 'callback',
                    }, ['hours' => self::WAITING_HOURS]),
                    ...$order->alerts->where('key', '!=', 'problem:change_asked')->pluck('text'),
                ],
            ])->all()];
        }

        $open = fn () => Alert::whereNull('done_at')->where('is_test', false);
        foreach (self::ALERTS as $group => $problems) {
            $groups[$group] = self::alerts($open()->whereIn('key', array_map(fn ($problem) => "problem:$problem", $problems)));
        }
        // What the seller's own automations wrote, unless it is already said above.
        $groups['own'] = self::alerts($open()->where('key', 'not like', 'problem:%')->whereNotIn('order_id', $listed));

        return array_filter(array_replace(array_flip(['no_answer', 'waiting', 'store', 'contact', 'city', 'message', 'delivery', 'parcel', 'company', 'own']), $groups), fn ($group) => $group['total'] > 0);
    }

    /** @return array<string, mixed> */
    private static function alerts($query): array
    {
        $total = (clone $query)->count();

        // Most groups are empty: nothing more to ask.
        return ['total' => $total, 'more' => null, 'items' => $total === 0 ? [] : $query->with('order')->oldest('id')->limit(self::SHOWN)->get()->map(function (Alert $alert) {
            $problem = Str::after($alert->key, 'problem:');
            $fix = route('orders.show', [$alert->order_id, 'corriger' => 1]);
            $route = ['phone_unclear' => $fix, 'city_unclear' => $fix, 'city_unknown' => route('settings.cities'), 'courier_missing' => route('settings.connect'), 'courier_rejected' => route('settings.connect'),
                'whatsapp_missing' => route('settings.whatsapp'), 'whatsapp_rejected' => route('settings.whatsapp'), 'template_waiting' => route('settings.whatsapp'), 'template_refused' => route('settings.whatsapp')][$problem] ?? null;

            return [
                'order' => $alert->order, 'texts' => [$alert->text], 'link' => $route === null ? null : [__("alerts.links.$problem"), $route],
                'alert' => in_array($problem, self::SOLVED_ALONE, true) ? null : $alert->id,
            ];
        })->all()];
    }
}
