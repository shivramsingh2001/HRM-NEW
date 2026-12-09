<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit log Phase 4 — optional: delete company audit_logs rows (and their HMAC
 * signatures) older than AUDIT_LOG_RETENTION_DAYS. Off by default (0 = keep forever).
 * Platform rows (tenant_id NULL, Super Admin panel) are never touched.
 */
class AuditPrune extends Command
{
    protected $signature = 'audit:prune {--days= : Override AUDIT_LOG_RETENTION_DAYS}';

    protected $description = 'Delete company audit log rows older than AUDIT_LOG_RETENTION_DAYS (off when 0)';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('audit.retention_days', 0));
        if ($days <= 0) {
            $this->info('Audit log retention is off (AUDIT_LOG_RETENTION_DAYS = 0) — nothing deleted.');

            return self::SUCCESS;
        }
        $days = max(30, $days); // never less than a month, even by mistake
        $cutoff = now()->subDays($days);
        $total = 0;
        do {
            $ids = DB::table('audit_logs')->whereNotNull('tenant_id')->where('created_at', '<', $cutoff)->limit(2000)->pluck('id')->all();
            if ($ids) {
                DB::table('sa_audit_signatures')->whereIn('audit_log_id', $ids)->delete();
                $total += DB::table('audit_logs')->whereIn('id', $ids)->delete();
            }
        } while ($ids);
        $this->info("Deleted {$total} audit log row(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
