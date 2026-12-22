<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual employee IDs, Phase 1 (2026-12-16):
 *  - tenants.employee_id_mode: 'auto' (default — today's behaviour) or 'manual' (the company types IDs)
 *
 * Changed 2026-12-22: this migration no longer swaps the users index to "unique per company".
 * Employee IDs stay unique across ALL companies (users_employee_id_unique) — see
 * 2026_12_22_000001_employee_id_unique_across_companies, which restores that index on databases
 * where the earlier version of this migration already ran. Guarded / re-runnable.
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
    }

    public function down(): void
    {
        if (Schema::hasColumn('tenants', 'employee_id_mode')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('employee_id_mode');
            });
        }
    }
};
