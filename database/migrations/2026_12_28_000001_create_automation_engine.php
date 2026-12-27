<?php

use App\Automations\Templates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('asked_at')->nullable();
            // Set by any answer: the customer's, or the seller confirming by phone.
            $table->timestamp('answered_at')->nullable();
        });

        // The same kind of line can now appear twice in a journey, such as two messages.
        Schema::table('order_steps', function (Blueprint $table) {
            $table->dropUnique(['order_id', 'type']);
            $table->index('order_id');
        });

        // What happened to an order. Saved with the change itself, so a lost queue loses nothing.
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('key', 100);
            $table->timestamp('processed_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['order_id', 'key']);
        });

        // Never changed once written: a started run keeps the version it began with.
        Schema::create('automation_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->json('definition');
            $table->timestamp('created_at');
            $table->unique(['automation_id', 'number']);
        });

        Schema::table('automations', function (Blueprint $table) {
            $table->foreignId('version_id')->nullable()->constrained('automation_versions')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            // The one chosen in the guided setup.
            $table->timestamp('chosen_at')->nullable();
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('automation_versions')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('order_events')->cascadeOnDelete();
            $table->string('status', 20);
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamp('resume_at')->nullable();
            // While an outside service is being called.
            $table->timestamp('busy_until')->nullable();
            $table->string('reason', 30)->nullable();
            $table->json('log');
            $table->timestamps();
            // One event starts an automation once.
            $table->unique(['automation_id', 'event_id']);
            $table->index(['status', 'resume_at']);
            $table->index('order_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('automation_runs')->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->char('text_hash', 64);
            $table->text('text');
            // sending, retry (surely not sent), sent, uncertain (never sent again), dropped
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['run_id', 'position']);
            // Whatever the automation, a customer never gets the same text twice for one order.
            $table->unique(['order_id', 'text_hash']);
        });

        Schema::create('parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('run_id')->nullable()->constrained('automation_runs')->nullOnDelete();
            // creating, retry (surely not created), created, uncertain (never retried alone)
            $table->string('status', 20);
            $table->string('tracking_number')->nullable();
            $table->timestamps();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->text('text');
            $table->boolean('is_test')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'key']);
        });

        foreach (DB::table('automations')->get() as $row) {
            $version = DB::table('automation_versions')->insertGetId([
                'seller_id' => $row->seller_id, 'automation_id' => $row->id, 'number' => 1,
                'definition' => json_encode(Templates::definition($row->template)), 'created_at' => now(),
            ]);
            DB::table('automations')->where('id', $row->id)->update([
                'version_id' => $version, 'chosen_at' => $row->created_at, 'activated_at' => $row->active ? now() : null,
            ]);
        }
        Schema::table('automations', fn (Blueprint $table) => $table->dropColumn('rules'));
    }

    public function down(): void
    {
        Schema::table('automations', function (Blueprint $table) {
            $table->json('rules')->default('[]');
            $table->dropConstrainedForeignId('version_id');
            $table->dropColumn(['activated_at', 'chosen_at']);
        });
        foreach (['alerts', 'parcels', 'messages', 'automation_runs', 'automation_versions', 'order_events'] as $table) {
            Schema::drop($table);
        }
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['asked_at', 'answered_at']));
    }
};
