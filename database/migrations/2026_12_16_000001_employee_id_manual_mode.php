<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual employee IDs, Phase 1 (2026-12-16):
 *  - tenants.employee_id_mode: 'auto' (default — today's behaviour) or 'manual' (the company types IDs)
 *  - employee IDs unique PER COMPANY instead of across every company: users_employee_id_unique
 *    (employee_id) → users_tenant_employee_id_unique (tenant_id, employee_id). The column collation is
 *    case-insensitive, so "abc-1" and "ABC-1" stay one ID inside a company.
 * Guarded / re-runnable. Stops before touching the index if a company already has duplicate IDs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenants', 'employee_id_mode')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->string('employee_id_mode', 10)->default('auto')->after('employee_id_prefix');
            });
        }

        $dupes = DB::select('SELECT tenant_id, employee_id, COUNT(*) AS c FROM users
            WHERE employee_id IS NOT NULL GROUP BY tenant_id, employee_id HAVING c > 1 LIMIT 10');
        if ($dupes) {
            $list = collect($dupes)->map(fn ($d) => "tenant {$d->tenant_id}: {$d->employee_id} ×{$d->c}")->implode(', ');
            throw new RuntimeException("Duplicate employee IDs inside a company — fix these first: {$list}");
        }

        $indexes = collect(DB::select('SHOW INDEX FROM users'))->pluck('Key_name')->unique();
        if (! $indexes->contains('users_tenant_employee_id_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique(['tenant_id', 'employee_id'], 'users_tenant_employee_id_unique');
            });
        }
        if ($indexes->contains('users_employee_id_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_employee_id_unique');
            });
        }
    }

    public function down(): void
    {
        $indexes = collect(DB::select('SHOW INDEX FROM users'))->pluck('Key_name')->unique();
        $crossTenant = DB::select('SELECT employee_id FROM users WHERE employee_id IS NOT NULL
            GROUP BY employee_id HAVING COUNT(*) > 1 LIMIT 1');
        if (! $indexes->contains('users_employee_id_unique') && ! $crossTenant) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('employee_id', 'users_employee_id_unique');
            });
        }
        if ($indexes->contains('users_tenant_employee_id_unique') && ! $crossTenant) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_tenant_employee_id_unique');
            });
        }
        if (Schema::hasColumn('tenants', 'employee_id_mode')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('employee_id_mode');
            });
        }
    }
};
