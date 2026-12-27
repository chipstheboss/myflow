<?php

use App\Models\Order;
use App\Support\Text;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // When the order first reached each stop. Kept afterwards, even if it is then returned.
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('out_for_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            // The delivery company gave the money to the seller.
            $table->timestamp('paid_at')->nullable();
            // Written by the Order model, to find an order whatever the accents, spaces and way of writing a phone.
            $table->text('search')->default('');
            $table->string('city_key')->default('');
            $table->index(['seller_id', 'status']);
        });
        Schema::table('alerts', fn (Blueprint $table) => $table->index(['seller_id', 'done_at']));

        // The history already has these dates.
        foreach ([
            'confirmed_at' => ['confirmed', 'confirmed_by_automation'],
            'shipped_at' => ['picked_up', 'in_transit', 'shipped'],
            'out_for_delivery_at' => ['out_for_delivery'],
            'delivered_at' => ['delivered'],
        ] as $column => $types) {
            $words = implode(',', array_fill(0, count($types), '?'));
            DB::update("UPDATE orders SET $column = first.at FROM (SELECT order_id, MIN(created_at) AS at FROM order_steps
                WHERE type IN ($words) GROUP BY order_id) AS first WHERE first.order_id = orders.id", $types);
        }
        DB::table('orders')->select(['id', 'number', 'customer_name', 'customer_phone', 'tracking_number', 'city'])->chunkById(500, function ($orders) {
            foreach ($orders as $order) {
                DB::table('orders')->where('id', $order->id)->update([
                    'search' => Order::searchable($order->number, $order->customer_name, $order->customer_phone, $order->tracking_number),
                    'city_key' => Text::cityKey($order->city),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('alerts', fn (Blueprint $table) => $table->dropIndex(['seller_id', 'done_at']));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['seller_id', 'status']);
            $table->dropColumn(['confirmed_at', 'shipped_at', 'out_for_delivery_at', 'delivered_at', 'paid_at', 'search', 'city_key']);
        });
    }
};
