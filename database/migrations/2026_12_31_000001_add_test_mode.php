<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empty for a version that was only tested: it was never published.
        Schema::table('automation_versions', fn (Blueprint $table) => $table->unsignedInteger('number')->nullable()->change());

        Schema::table('orders', function (Blueprint $table) {
            // The only thing that runs for an order of the test mode.
            $table->foreignId('test_version_id')->nullable()->constrained('automation_versions')->nullOnDelete();
            // The customer pressed the third button: they want a call before deciding.
            $table->timestamp('callback_at')->nullable();
        });
        DB::statement('UPDATE orders SET test_version_id = automations.version_id FROM automations
            WHERE automations.test_order_id = orders.id AND orders.is_test AND orders.connection_id IS NULL');
        // Whatever the code does, a real order can never enter the test mode.
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_only_fake_tested CHECK (test_version_id IS NULL OR (is_test AND connection_id IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_only_fake_tested');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('test_version_id');
            $table->dropColumn('callback_at');
        });
        DB::table('automation_versions')->whereNull('number')->delete();
        Schema::table('automation_versions', fn (Blueprint $table) => $table->unsignedInteger('number')->nullable(false)->change());
    }
};
