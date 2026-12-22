<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employee IDs unique across ALL companies again (2026-12-22, on request): one employee ID = one
 * person on the platform. Restores users_employee_id_unique (employee_id) and drops the per-company
 * users_tenant_employee_id_unique that the first version of 2026_12_16_000001 created.
 * The column collation is case-insensitive, so "abc-1" and "ABC-1" count as the same ID.
 *
 * Guarded / re-runnable: a no-op where the global index is already there and the per-company one
 * never was (e.g. the live server). Stops — changing nothing — if an ID is already used twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $dupes = DB::select('SELECT employee_id, COUNT(*) AS c, COUNT(DISTINCT tenant_id) AS companies FROM users
            WHERE employee_id IS NOT NULL GROUP BY employee_id HAVING c > 1 LIMIT 10');
        if ($dupes) {
            $list = collect($dupes)->map(fn ($d) => "{$d->employee_id} ×{$d->c} ({$d->companies} companies)")->implode(', ');
            throw new RuntimeException("Employee IDs used more than once — change these first: {$list}");
        }

        $indexes = collect(DB::select('SHOW INDEX FROM users'))->pluck('Key_name')->unique();
        if (! $indexes->contains('users_employee_id_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('employee_id', 'users_employee_id_unique');
            });
        }
        if ($indexes->contains('users_tenant_employee_id_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_tenant_employee_id_unique');
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: going back to "unique per company" is a product decision, not a rollback.
    }
};
