<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The delivery companies that sellers use and MyFlow does not know yet.
        Schema::create('courier_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_key', 60);
            $table->timestamps();
            $table->unique(['seller_id', 'name_key']);
        });
    }

    public function down(): void
    {
        Schema::drop('courier_requests');
    }
};
