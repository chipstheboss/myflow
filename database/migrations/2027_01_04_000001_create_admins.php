<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Apart from the sellers: no sign-up form can ever create one.
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::table('sellers', fn (Blueprint $table) => $table->timestamp('blocked_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $table) => $table->dropColumn('blocked_at'));
        Schema::dropIfExists('admins');
    }
};
