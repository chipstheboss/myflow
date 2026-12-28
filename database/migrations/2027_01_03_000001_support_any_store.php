<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connections', function (Blueprint $table) {
            // Chosen by the seller, for stores.
            $table->string('name', 60)->nullable();
            // The store refuses our statuses, or no longer answers. Its own orders may still arrive.
            $table->string('send_problem', 20)->nullable();
            $table->dropUnique(['seller_id', 'kind', 'company']);
        });
        // Several stores of the same type, but each delivery company once.
        DB::statement("CREATE UNIQUE INDEX connections_one_courier ON connections (seller_id, company) WHERE kind = 'courier'");
        DB::statement('CREATE INDEX connections_seller ON connections (seller_id, kind)');
        DB::table('connections')->where('kind', 'ellectroma')->update(['kind' => 'store', 'company' => 'custom_site']);

        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_phone', 40)->change();
            $table->string('external_id', 100)->nullable();
            $table->char('currency', 3)->default('MAD');
            $table->string('payment_method', 20)->default('cash_on_delivery');
            $table->timestamp('ordered_at')->nullable();
            // The last change the store told us: an older one is ignored.
            $table->timestamp('store_changed_at')->nullable();
            $table->boolean('city_unclear')->default(false);
            // False for old imported orders: automations leave them alone.
            $table->boolean('automated')->default(true);
        });
        DB::table('orders')->update(['external_id' => DB::raw('number')]);
        Schema::table('orders', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable(false)->change();
            $table->dropUnique(['connection_id', 'number']);
            // The same order sent twice is saved once, and two stores may both have an order 1.
            $table->unique(['connection_id', 'external_id']);
        });

        // Everything a store told us, once each.
        Schema::create('store_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->char('key', 64);
            $table->string('external_id', 100);
            $table->timestamp('happened_at');
            // A change that arrived before its order. Emptied once applied.
            $table->text('waiting')->nullable()->comment('Encrypted');
            $table->timestamps();
            $table->unique(['connection_id', 'key']);
            $table->index(['connection_id', 'external_id']);
            $table->index('created_at');
        });

        // What we tell a store. Written with the change itself, then sent by the queue.
        Schema::create('status_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('status', 20);
            $table->string('tracking_number')->nullable();
            // waiting, sent, failed, dropped
            $table->string('state', 10)->default('waiting');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('next_at');
            $table->timestamps();
            $table->index(['state', 'next_at']);
            $table->index(['order_id', 'state']);
        });

        // A file being read. Its orders are erased at the end.
        Schema::create('store_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->boolean('start');
            $table->text('rows')->nullable()->comment('Encrypted');
            foreach (['total', 'done', 'added', 'failed'] as $count) {
                $table->unsignedInteger($count)->default(0);
            }
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // The platforms that sellers use and MyFlow does not know yet.
        Schema::create('store_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_key', 60);
            $table->timestamps();
            $table->unique(['seller_id', 'name_key']);
        });
    }

    /** Only possible while each seller has one store. */
    public function down(): void
    {
        foreach (['store_requests', 'store_imports', 'status_notices', 'store_deliveries'] as $table) {
            Schema::drop($table);
        }
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['connection_id', 'external_id']);
            $table->unique(['connection_id', 'number']);
            $table->dropColumn(['external_id', 'currency', 'payment_method', 'ordered_at', 'store_changed_at', 'city_unclear', 'automated']);
        });
        DB::table('connections')->where('kind', 'store')->update(['kind' => 'ellectroma', 'company' => '']);
        DB::statement('DROP INDEX connections_one_courier');
        DB::statement('DROP INDEX connections_seller');
        Schema::table('connections', function (Blueprint $table) {
            $table->dropColumn(['name', 'send_problem']);
            $table->unique(['seller_id', 'kind', 'company']);
        });
    }
};
