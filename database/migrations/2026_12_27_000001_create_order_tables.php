<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            // Part of the address given to the store: long and random, unlike the id.
            $table->ulid('public_id')->unique();
            $table->text('credentials')->comment('Encrypted');
            $table->timestamp('check_started_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('simulated')->default(false);
            $table->string('problem', 20)->nullable();
            $table->timestamps();
            $table->unique(['seller_id', 'kind']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 64);
            $table->boolean('is_test')->default(false);
            $table->string('customer_name');
            $table->string('customer_phone', 20);
            $table->string('city');
            $table->text('address');
            $table->decimal('total', 10, 2);
            $table->json('items');
            $table->string('status', 20)->default('received');
            $table->timestamp('status_changed_at');
            $table->string('tracking_number')->nullable();
            $table->timestamps();
            // The same order sent twice is saved once.
            $table->unique(['connection_id', 'number']);
            $table->index(['seller_id', 'created_at']);
            $table->index(['status', 'status_changed_at']);
        });

        Schema::create('order_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('source', 20);
            $table->boolean('simulated')->default(false);
            $table->text('text')->nullable();
            $table->timestamp('created_at');
            // A job that runs twice cannot do the same thing twice.
            $table->unique(['order_id', 'type']);
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('template', 30);
            $table->json('rules');
            $table->boolean('active')->default(false);
            $table->foreignId('test_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();
            $table->unique(['seller_id', 'template']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automations');
        Schema::dropIfExists('order_steps');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('connections');
    }
};
