<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Supabase can show the tables of "public" on its own web address, to its "anon" and "authenticated" roles.
 * MyFlow never uses that address, so both lose every right, on these tables and on those created later.
 * First of all migrations: no table is open even for a moment. Elsewhere the roles do not exist and nothing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('pg_roles')->whereIn('rolname', ['anon', 'authenticated'])->pluck('rolname') as $role) {
            foreach (['tables', 'sequences', 'functions'] as $kind) {
                DB::statement("revoke all on all $kind in schema public from $role");
                DB::statement("alter default privileges in schema public revoke all on $kind from $role");
            }
        }
    }

    public function down(): void
    {
        // Never opened again by a rollback.
    }
};
