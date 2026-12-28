<?php

namespace App\Services;

use App\Enums\IncidentType;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Incident;
use App\Models\Order;
use App\Models\Parcel;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Writes down what goes wrong, for the admin. The seller is told by Alerts and the connection's state.
 *
 * A problem that comes back while its line is open adds to that line. Only a reason is saved, never an error's text.
 */
class Incidents
{
    /** A step of an automation could not be done. No reason: nobody knows more than before. */
    public static function step(Order $order, AutomationRun $run, bool $isParcel, ?string $reason, bool $tried = false): void
    {
        if ($order->isTrial() || $order->connection_id === null) {
            return;
        }
        self::write($isParcel ? IncidentType::Parcel : IncidentType::Message, $reason, $isParcel ? "parcel:{$order->id}" : "message:{$run->id}:{$run->position}",
            ['order_id' => $order->id, 'run_id' => $run->id, 'is_test' => $order->is_test], $tried);
    }

    /** A step went well, or no longer has a reason to be. What may have reached someone still needs a look. */
    public static function stepSettled(AutomationRun $run): void
    {
        self::close(['run_id' => $run->id]);
    }

    public static function orderCancelled(Order $order): void
    {
        self::close(['order_id' => $order->id]);
    }

    public static function parcelExists(Order $order): void
    {
        self::solved("parcel:{$order->id}");
    }

    public static function connection(Connection $connection, IncidentType $type, string $key, string $reason, int $tries = 1): void
    {
        self::write($type, $reason, "$key:{$connection->id}", ['connection_id' => $connection->id, 'is_test' => $connection->simulated], true, $tries);
    }

    /** One file is one line, however many of its orders are missing. */
    public static function file(Connection $connection, int $importId): void
    {
        self::write(IncidentType::Order, 'bad_lines', "file:$importId", ['connection_id' => $connection->id, 'is_test' => $connection->simulated], false, 1);
    }

    public static function noNews(Parcel $parcel): void
    {
        self::write(IncidentType::DeliveryStatus, 'no_news', "parcel_news:{$parcel->id}",
            ['order_id' => $parcel->order_id, 'connection_id' => $parcel->connection_id, 'parcel_id' => $parcel->id, 'is_test' => (bool) $parcel->order?->is_test], true);
    }

    public static function solved(string ...$keys): void
    {
        Incident::open()->whereIn('key', $keys)->update(['resolved_at' => now()]);
    }

    /** @param array<string, int> $of */
    private static function close(array $of): void
    {
        Incident::open()->where($of)->where('reason', '!=', 'uncertain')->update(['resolved_at' => now()]);
    }

    /**
     * One statement, because the same problem can arrive twice at the same instant.
     *
     * @param  array<string, mixed>  $about
     * @param  bool  $tried  something was tried and did not work, so it counts
     */
    private static function write(IncidentType $type, ?string $reason, string $key, array $about, bool $tried, int $tries = 1): void
    {
        $about += ['order_id' => null, 'connection_id' => null, 'run_id' => null, 'parcel_id' => null];
        DB::statement('INSERT INTO incidents (seller_id, type, reason, key, order_id, connection_id, run_id, parcel_id, is_test, attempts, happened_at, last_at)
            VALUES (:seller, :type, COALESCE(:reason, \'unknown\'), :key, :order_id, :connection_id, :run_id, :parcel_id, :is_test, :attempts, :now, :now2)
            ON CONFLICT (seller_id, key) WHERE resolved_at IS NULL DO UPDATE SET
                reason = COALESCE(:reason2, incidents.reason), run_id = EXCLUDED.run_id, last_at = EXCLUDED.last_at, retried_at = NULL,
                attempts = CASE WHEN :tried THEN GREATEST(COALESCE(incidents.attempts, 0) + 1, EXCLUDED.attempts) ELSE incidents.attempts END', [
            'seller' => app(Tenant::class)->id(), 'type' => $type->value, 'reason' => $reason, 'reason2' => $reason, 'key' => $key, ...$about, 'is_test' => $about['is_test'] ? 'true' : 'false',
            // Without a reason, a try surely happened, but nobody counted it.
            'attempts' => $tried || $type === IncidentType::Order ? $tries : ($reason === null ? null : 0),
            'now' => now(), 'now2' => now(), 'tried' => $tried ? 'true' : 'false',
        ]);
    }
}
