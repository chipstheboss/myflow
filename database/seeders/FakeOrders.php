<?php

namespace Database\Seeders;

use App\Automations\Templates;
use App\Couriers\Couriers;
use App\Enums\OrderStatus;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Support\Tenant;
use App\Support\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Many finished orders at once, to check the speed and the look of the screens. Every customer is invented.
 * Written directly in the database: no automation starts, and nothing is ever sent or asked for them.
 */
class FakeOrders
{
    private const NAMES = ['Amina Essai', 'Youssef Exemple', 'Khadija Fictive', 'Mehdi Modèle', 'Salma Inventée', 'Hélène Démo', 'Karim Test', 'Nadia Imaginaire'];

    private const CITIES = ['Casablanca', 'Rabat', 'Fès', 'FES', 'Marrakech', 'Tanger', 'Agadir', 'Kénitra', 'casablanca', 'Oujda', 'Meknès', 'Salé', 'Tétouan'];

    private const PRODUCTS = ['Écouteurs sans fil' => 249, 'Montre connectée' => 399, 'Lampe de bureau' => 129, 'Sac à dos' => 219, 'Mixeur portable' => 179, 'Support téléphone' => 59];

    /** Out of 20 orders */
    private const STATUSES = ['delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'delivered',
        'returned', 'returned', 'refused', 'cancelled', 'cancelled', 'cancelled', 'to_call', 'awaiting_reply', 'out_for_delivery', 'shipped', 'parcel_created'];

    public static function create(Seller $seller, int $count, int $days = 60): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Fake orders never enter a real shop.');
        }
        app(Tenant::class)->run($seller->id, fn () => DB::transaction(fn () => self::write($seller, $count, $days)));
    }

    private static function write(Seller $seller, int $count, int $days): void
    {
        $store = Connection::where('kind', 'ellectroma')->first()
            ?? Connection::create(['kind' => 'ellectroma', 'credentials' => ['key' => Str::random(40)], 'verified_at' => now(), 'simulated' => true]);
        $automation = Automation::whereNotNull('version_id')->first() ?? tap(Templates::for('confirm_ship'))->refresh();
        $companies = Couriers::codes();
        $batch = Str::upper(Str::random(4));
        $orders = [];
        // The oldest first, like real orders
        for ($i = 0; $i < $count; $i++) {
            $status = OrderStatus::from(self::STATUSES[$i * 7 % 20]);
            // Old enough to be finished by now
            $created = now()->subDays(3)->subMinutes((int) (($count - $i) * $days * 1440 / ($count + 1)));
            $confirmed = $status === OrderStatus::Cancelled || in_array($status, [OrderStatus::ToCall, OrderStatus::AwaitingReply], true) ? null : $created->copy()->addMinutes(30);
            $shipped = $confirmed === null || $status === OrderStatus::ParcelCreated ? null : $confirmed->copy()->addHours(5);
            $out = $shipped === null || $status === OrderStatus::Shipped ? null : $shipped->copy()->addHours(12 + $i % 30);
            $delivered = $status === OrderStatus::Delivered ? $out->copy()->addHours(3) : null;
            $names = array_keys(self::PRODUCTS);
            $items = [['name' => $names[$i % 6], 'quantity' => 1 + ($i % 9 === 0 ? 1 : 0), 'unit_price' => self::PRODUCTS[$names[$i % 6]].'.00']];
            if ($i % 5 === 0) {
                $items[] = ['name' => $names[($i + 2) % 6], 'quantity' => 1, 'unit_price' => self::PRODUCTS[$names[($i + 2) % 6]].'.00'];
            }
            $number = sprintf('FAUX-%s-%04d', $batch, $i + 1);
            $name = self::NAMES[$i % 8];
            $phone = '+2126000'.str_pad((string) ($i % 100000), 5, '0', STR_PAD_LEFT);
            $city = self::CITIES[$i * 5 % 13];
            $tracking = $confirmed === null ? null : sprintf('FX%s%05d', $batch, $i);
            $orders[$number] = [
                'seller_id' => $seller->id, 'connection_id' => $store->id, 'number' => $number, 'is_test' => false, 'customer_name' => $name, 'customer_phone' => $phone,
                'city' => $city, 'address' => ($i + 1).' rue de l’Exemple', 'total' => array_sum(array_map(fn ($item) => $item['quantity'] * $item['unit_price'], $items)),
                'items' => json_encode($items), 'status' => $status->value, 'status_changed_at' => $delivered ?? $out ?? $shipped ?? $confirmed ?? $created->copy()->addMinutes(20),
                'tracking_number' => $tracking, 'confirmed_at' => $confirmed, 'answered_at' => $confirmed, 'shipped_at' => $shipped, 'out_for_delivery_at' => $out, 'delivered_at' => $delivered,
                'paid_at' => $delivered !== null && $i % 3 === 0 ? $delivered->copy()->addHours(6) : null,
                'search' => Order::searchable($number, $name, $phone, $tracking), 'city_key' => Text::cityKey($city), 'created_at' => $created, 'updated_at' => $created,
            ];
        }
        $insert = function (string $table, array $rows): void {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        };
        $insert('orders', array_values($orders));
        $ids = Order::whereIn('number', array_keys($orders))->pluck('id', 'number');

        $steps = $parcels = $events = [];
        $i = 0;
        foreach ($orders as $number => $order) {
            $base = ['seller_id' => $seller->id, 'order_id' => $ids[$number]];
            foreach (array_filter([
                'received' => $order['created_at'], 'message_sent' => $order['created_at'], 'confirmed' => $order['confirmed_at'],
                'parcel_created' => $order['confirmed_at'], 'picked_up' => $order['shipped_at'], 'out_for_delivery' => $order['out_for_delivery_at'],
                'delivery_failed' => $order['status'] === 'refused' ? $order['status_changed_at'] : null, 'delivered' => $order['delivered_at'],
                'returned' => $order['status'] === 'returned' ? $order['status_changed_at'] : null, 'cancelled' => $order['status'] === 'cancelled' ? $order['status_changed_at'] : null,
                'to_call' => $order['status'] === 'to_call' ? $order['status_changed_at'] : null,
            ]) as $type => $at) {
                $steps[] = $base + ['type' => $type, 'source' => 'store', 'simulated' => true, 'created_at' => $at];
            }
            if ($order['confirmed_at'] !== null) {
                $parcels[] = $base + [
                    'status' => 'created', 'tracking_number' => $order['tracking_number'], 'company' => $companies[$i % count($companies)], 'reference' => "MF-{$ids[$number]}",
                    'delivery_status' => ['refused' => 'delivery_failed', 'parcel_created' => 'created', 'shipped' => 'picked_up'][$order['status']] ?? $order['status'],
                    'created_at' => $order['confirmed_at'], 'updated_at' => $order['confirmed_at'],
                ];
            }
            $events[] = $base + ['type' => 'order_received', 'key' => 'order_received', 'processed_at' => $order['created_at'], 'created_at' => $order['created_at'], 'updated_at' => $order['created_at']];
            $i++;
        }
        $insert('order_steps', $steps);
        $insert('parcels', $parcels);
        $insert('order_events', $events);

        $statuses = $ids->mapWithKeys(fn ($id, $number) => [$id => $orders[$number]['status']]);
        $runs = DB::table('order_events')->whereIn('order_id', $ids->values())->get(['id', 'order_id', 'created_at'])->map(fn ($event) => [
            'seller_id' => $seller->id, 'automation_id' => $automation->id, 'version_id' => $automation->version_id, 'order_id' => $event->order_id, 'event_id' => $event->id,
            // One in fifty did not work, so that the figures have something to say.
            'status' => $event->order_id % 50 === 0 ? 'failed' : ($statuses[$event->order_id] === 'cancelled' ? 'stopped' : 'done'),
            'reason' => $event->order_id % 50 !== 0 && $statuses[$event->order_id] === 'cancelled' ? 'cancelled' : null,
            'position' => 1, 'log' => json_encode([['step' => 1, 'result' => 'sent', 'at' => $event->created_at]]), 'created_at' => $event->created_at, 'updated_at' => now(),
        ])->all();
        $insert('automation_runs', $runs);
        // PostgreSQL learns the new sizes, as it does alone after a while.
        DB::statement('ANALYZE orders, parcels, order_steps, automation_runs');
    }
}
