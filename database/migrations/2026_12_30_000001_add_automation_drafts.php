<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automations', function (Blueprint $table) {
            // Empty once the seller has made it their own: its name is then in "name".
            $table->string('template', 30)->nullable()->change();
            $table->string('name', 80)->nullable();
            // What the seller is writing. The running version does not see it.
            $table->json('draft')->nullable();
            // Only hidden: its runs hold the messages already sent, which must never be sent again.
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        DB::table('automations')->whereNull('template')->delete();
        Schema::table('automations', function (Blueprint $table) {
            $table->dropColumn(['name', 'draft', 'deleted_at']);
            $table->string('template', 30)->nullable(false)->change();
        });
    }
};
