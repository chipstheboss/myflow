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
            $table->timestamp('listening_at')->nullable()->comment('WhatsApp: when Meta confirmed the address that receives the answers');
            $table->timestamp('live_since')->nullable()->comment('WhatsApp: from then on, a real order never gets a simulated message');
        });
        DB::statement("CREATE UNIQUE INDEX connections_one_whatsapp ON connections (seller_id) WHERE kind = 'whatsapp'");

        Schema::table('messages', function (Blueprint $table) {
            $table->string('external_id', 200)->nullable()->index()->comment('Given by WhatsApp');
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->char('hash', 64)->comment('Text, buttons and WhatsApp account');
            $table->string('name', 60);
            $table->string('language', 10);
            $table->text('text');
            $table->json('buttons');
            $table->string('status', 20)->index();
            $table->timestamps();
            $table->unique(['connection_id', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::drop('whatsapp_templates');
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('external_id'));
        DB::statement('DROP INDEX connections_one_whatsapp');
        Schema::table('connections', fn (Blueprint $table) => $table->dropColumn(['listening_at', 'live_since']));
    }
};
