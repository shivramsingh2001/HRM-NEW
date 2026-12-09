<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log Phase 3 — Settings → Audit Log reads attendance_logs by company + date
 * (App\Services\Audit\AuditLogQuery). The table had no tenant index, so every page
 * load scanned it. Run with --path only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->hasIndex()) {
            Schema::table('attendance_logs', fn (Blueprint $t) => $t->index(['tenant_id', 'created_at'], 'attendance_logs_tenant_created_index'));
        }
    }

    public function down(): void
    {
        if ($this->hasIndex()) {
            Schema::table('attendance_logs', fn (Blueprint $t) => $t->dropIndex('attendance_logs_tenant_created_index'));
        }
    }

    private function hasIndex(): bool
    {
        return DB::select("SHOW INDEX FROM attendance_logs WHERE Key_name = 'attendance_logs_tenant_created_index'") !== [];
    }
};
