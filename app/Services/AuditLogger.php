<?php

namespace App\Services;

use App\Services\Audit\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Generic, reusable "who did what when" audit trail. Reuses the exact
 * audit_logs + HMAC-signed sa_audit_signatures pattern already proven in
 * production for auth events (AuthAuditService) and Super Admin
 * impersonation, rather than inventing a per-module mechanism (like
 * Payroll's separate, unsigned payroll_audit_logs table/LogsPayrollActivity
 * trait). AuthAuditService now delegates to this — its public methods and
 * callers are unchanged. Any module (Leave, Expense, Task, ...) can call
 * `record()` directly the same way; Eloquent models get field-level history
 * through the App\Traits\Auditable trait, which also writes here.
 *
 * Audit log Phase 1 (2026-12-09): every row also gets batch_id + source
 * (and subject_user_id when the caller knows the employee) from AuditContext,
 * and a tenant_user call made during a Super Admin impersonation session is
 * stored as super_admin_impersonating. The new columns are only written once
 * the 2026_12_09_000001 migration has run, so older databases keep working.
 *
 * Best-effort and non-blocking: a logging failure must never break the
 * business action it's recording.
 */
class AuditLogger
{
    private static ?bool $hasChangeColumns = null;

    /**
     * @param  array<string,mixed>  $old
     * @param  array<string,mixed>  $new
     * @param  array{subject_user_id?:int|null}  $meta
     */
    public function record(
        string $actorType,
        ?int $actorId,
        ?int $tenantId,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        array $old = [],
        array $new = [],
        array $meta = [],
    ): void {
        try {
            $context = app(AuditContext::class);
            $row = $context->actor($actorType, $actorId) + [
                'tenant_id' => $tenantId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'old_values' => $old ? json_encode($old) : null,
                'new_values' => $new ? json_encode($new) : null,
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
                'created_at' => now(),
            ];
            if (self::hasChangeColumns()) {
                $row['subject_user_id'] = $meta['subject_user_id'] ?? null;
                $row['batch_id'] = $context->batchId();
                $row['source'] = $context->source();
            }

            $id = DB::table('audit_logs')->insertGetId($row);

            $key = (string) config('audit.hmac_key', '');
            if ($key !== '' && $id) {
                $r = DB::table('audit_logs')->find($id);
                $canonical = implode('|', [
                    $r->id, $r->actor_type, $r->actor_id ?? '', $r->impersonating_user_id ?? '',
                    $r->tenant_id ?? '', $r->action, $r->entity_type ?? '', $r->entity_id ?? '',
                    $r->old_values ?? '', $r->new_values ?? '', (string) $r->created_at,
                ]);
                DB::table('sa_audit_signatures')->updateOrInsert(
                    ['audit_log_id' => $id],
                    ['hmac' => hash_hmac('sha256', $canonical, $key), 'created_at' => now()],
                );
            }
        } catch (\Throwable $e) {
            Log::error('AuditLogger::record failed: ' . $e->getMessage());
        }
    }

    /** Whether the Phase 1 columns exist (checked once per process). */
    public static function hasChangeColumns(): bool
    {
        return self::$hasChangeColumns ??= Schema::hasColumn('audit_logs', 'batch_id');
    }
}
