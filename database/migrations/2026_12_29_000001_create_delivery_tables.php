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
            $table->dropUnique(['seller_id', 'kind']);
            // Empty for the store. Not null, because PostgreSQL would accept the same null twice.
            $table->string('company', 30)->default('');
            $table->json('cities')->nullable();
            // Too many requests: nothing is asked before this time.
            $table->timestamp('paused_until')->nullable();
            $table->unique(['seller_id', 'kind', 'company']);
        });
        // Kept, but not offered until its connector exists.
        DB::table('connections')->where('kind', 'ozon_express')->update(['kind' => 'courier', 'company' => 'ozon_express']);

        // The usual company.
        Schema::table('sellers', fn (Blueprint $table) => $table->string('courier', 30)->nullable());

        // The company's own word, or the company's name when the parcel is created.
        Schema::table('order_steps', fn (Blueprint $table) => $table->string('detail', 100)->nullable());

        Schema::table('parcels', function (Blueprint $table) {
            // Chosen once: a parcel never moves to another company.
            $table->string('company', 30)->default('test');
            $table->foreignId('connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 40)->nullable();
            $table->string('delivery_status', 20)->nullable();
            $table->string('original_status', 100)->nullable();
            $table->timestamp('news_at')->nullable();
            $table->timestamp('ask_at')->nullable()->index();
            $table->index(['connection_id', 'tracking_number']);
        });

        // Everything a company said, even late.
        Schema::create('parcel_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('status', 20);
            $table->string('original_status', 100);
            $table->timestamp('happened_at')->nullable();
            // False when it was late: it changed nothing.
            $table->boolean('applied');
            $table->timestamps();
            $table->unique(['parcel_id', 'key']);
        });

        Schema::create('courier_cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('company', 30);
            $table->string('city_key');
            $table->string('city');
            // Null: to recognise.
            $table->string('courier_city_id', 100)->nullable();
            $table->timestamps();
            $table->unique(['seller_id', 'company', 'city_key']);
        });

        Schema::create('city_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('city_key');
            $table->string('city');
            $table->string('company', 30);
            $table->timestamps();
            $table->unique(['seller_id', 'city_key']);
        });

        // The memory of the simulated companies.
        Schema::create('demo_parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('company', 50);
            $table->string('reference', 40);
            $table->string('tracking_number', 40)->unique();
            $table->string('word', 50);
            $table->unsignedInteger('moves')->default(0);
            $table->timestamp('moved_at');
            $table->string('updates_to')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['demo_parcels', 'city_rules', 'courier_cities', 'parcel_updates'] as $table) {
            Schema::drop($table);
        }
        Schema::table('parcels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('connection_id');
            $table->dropColumn(['company', 'reference', 'delivery_status', 'original_status', 'news_at', 'ask_at']);
        });
        Schema::table('order_steps', fn (Blueprint $table) => $table->dropColumn('detail'));
        Schema::table('sellers', fn (Blueprint $table) => $table->dropColumn('courier'));
        Schema::table('connections', fn (Blueprint $table) => $table->dropUnique(['seller_id', 'kind', 'company']));
        DB::table('connections')->where('kind', 'courier')->update(['kind' => DB::raw('substr(company, 1, 20)')]);
        Schema::table('connections', function (Blueprint $table) {
            $table->dropColumn(['company', 'cities', 'paused_until']);
            $table->unique(['seller_id', 'kind']);
        });
    }
};
