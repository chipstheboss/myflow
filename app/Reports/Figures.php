<?php

namespace App\Reports;

use App\Couriers\Couriers;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The seller's results, counted by PostgreSQL from their orders. Fake orders are never counted.
 * A rate counts the orders received during the period, whatever happened to them since.
 */
final class Figures
{
    /** Below this, one order more or less would change a rate too much to mean anything. */
    public const ENOUGH = 5;

    public const PERIODS = ['7' => 7, '30' => 30, '90' => 90, 'tout' => null];

    /** Orders that went to a delivery company and are finished, well or badly. */
    private const OUTCOMES = "count(*) FILTER (WHERE status = 'delivered') AS delivered, count(*) FILTER (WHERE status = 'returned') AS returned,
        count(*) FILTER (WHERE status IN ('delivered', 'returned', 'refused')) AS finished";

    private readonly ?CarbonImmutable $since;

    public function __construct(string $period)
    {
        $days = self::PERIODS[$period];
        $this->since = $days === null ? null : now(config('myflow.timezone'))->toImmutable()->startOfDay()->subDays($days - 1)->utc();
    }

    /** Whole percent, or null when there is too little to say anything. */
    public static function rate(int $part, int $total): ?int
    {
        return $total < self::ENOUGH ? null : (int) round(100 * $part / $total);
    }

    public static function none(): bool
    {
        return self::real()->doesntExist();
    }

    public function totals(): object
    {
        return $this->orders()->selectRaw('count(*) AS received, count(confirmed_at) AS confirmed, '.self::OUTCOMES)->toBase()->first();
    }

    /** Whatever the period: what arrived today, and what the delivery companies have now. */
    public static function now(): object
    {
        $today = now(config('myflow.timezone'))->startOfDay()->utc();

        return self::real()->selectRaw('count(*) FILTER (WHERE created_at >= ?) AS today', [$today])
            ->selectRaw("count(*) FILTER (WHERE status IN ('shipped', 'out_for_delivery', 'refused')) AS delivering, count(*) FILTER (WHERE status = 'refused') AS failed")->toBase()->first();
    }

    /** Whatever the period: money does not become less due with time. */
    public static function cash(): object
    {
        return self::real()->cash()->where('status', 'delivered')->whereNull('paid_at')->selectRaw('count(*) AS orders, coalesce(sum(total), 0) AS total')->toBase()->first();
    }

    /** @return Collection<int, object> */
    public function byCompany(): Collection
    {
        $couriers = app(Couriers::class);
        // From the parcel's preparation, which every company has, to the delivery.
        $timed = "status = 'delivered' AND delivered_at >= parcel_at";

        return Order::query()->withoutGlobalScopes()->fromSub(
            $this->orders()->join('parcels', 'parcels.order_id', '=', 'orders.id')->where('parcels.status', 'created')
                ->select(['parcels.company', 'orders.status', 'orders.delivered_at', 'parcels.created_at AS parcel_at']),
            'sent',
        )->selectRaw('company, count(*) AS parcels, '.self::OUTCOMES.", count(*) FILTER (WHERE $timed) AS timed,
            avg(extract(epoch FROM delivered_at - parcel_at)) FILTER (WHERE $timed) AS seconds")
            ->groupBy('company')->orderByDesc('parcels')->orderBy('company')->toBase()->get()
            ->each(function (object $row) use ($couriers) {
                $row->name = $couriers->find($row->company)?->name() ?? $row->company;
                $row->time = $row->timed < self::ENOUGH ? null : self::duration((float) $row->seconds);
            });
    }

    /** @return Collection<int, object> */
    public function byCity(int $limit = 5): Collection
    {
        // Written in several ways, it is one city: the most common writing is shown.
        return $this->orders()->selectRaw('mode() WITHIN GROUP (ORDER BY city) AS name, count(*) AS received, count(confirmed_at) AS confirmed, '.self::OUTCOMES)
            ->groupBy('city_key')->orderByDesc('received')->orderBy('name')->limit($limit)->toBase()->get();
    }

    /** An order with two products counts once for each. @return Collection<int, object> */
    public function byProduct(int $limit = 5): Collection
    {
        return Order::query()->withoutGlobalScopes()->fromSub(
            $this->orders()->crossJoin(DB::raw('LATERAL json_array_elements(orders.items) AS item'))
                ->selectRaw("DISTINCT orders.id, trim(item->>'name') AS name, orders.status, orders.confirmed_at"),
            'sold',
        )->where('name', '!=', '')->selectRaw('name, count(*) AS received, count(confirmed_at) AS confirmed, '.self::OUTCOMES)
            ->groupBy('name')->orderByDesc('received')->orderBy('name')->limit($limit)->toBase()->get();
    }

    /** @return Collection<int, array{name: string, active: bool, orders: int, confirmed: int, failed: int}> */
    public function byAutomation(): Collection
    {
        $failed = "automation_runs.status = 'failed' OR (automation_runs.status = 'stopped'
            AND automation_runs.reason IN ('uncertain', 'refused', 'address_incomplete', 'other_currency', 'not_confirmed', 'limit')
            AND NOT (automation_runs.reason = 'uncertain' AND EXISTS (SELECT 1 FROM parcels WHERE parcels.order_id = orders.id AND parcels.status IN ('created', 'cancelled'))))";
        $counts = AutomationRun::join('orders', 'orders.id', '=', 'automation_runs.order_id')
            ->whereNotNull('orders.connection_id')->where('orders.is_test', false)
            ->when($this->since, fn ($query) => $query->where('orders.created_at', '>=', $this->since))
            ->selectRaw("automation_id, count(DISTINCT orders.id) AS orders, count(DISTINCT orders.id) FILTER (WHERE orders.confirmed_at IS NOT NULL) AS confirmed,
                count(DISTINCT orders.id) FILTER (WHERE $failed) AS failed")
            ->groupBy('automation_id')->toBase()->get()->keyBy('automation_id');

        return Automation::oldest('id')->get()->filter(fn ($automation) => $automation->active || $counts->has($automation->id))
            ->map(fn ($automation) => [
                'name' => $automation->title(), 'active' => $automation->active, 'orders' => $counts[$automation->id]->orders ?? 0,
                'confirmed' => $counts[$automation->id]->confirmed ?? 0, 'failed' => $counts[$automation->id]->failed ?? 0,
            ])->values();
    }

    private function orders(): Builder
    {
        return self::real()->when($this->since, fn ($query) => $query->where('orders.created_at', '>=', $this->since));
    }

    private static function real(): Builder
    {
        return Order::fromStore()->where('orders.is_test', false);
    }

    private static function duration(float $seconds): string
    {
        $hours = (int) round($seconds / 3600);

        return $hours < 48
            ? trans_choice('figures.hours', max(1, $hours), ['count' => max(1, $hours)])
            : __('figures.days', ['count' => rtrim(rtrim(number_format($seconds / 86400, 1, ',', ''), '0'), ',')]);
    }
}
