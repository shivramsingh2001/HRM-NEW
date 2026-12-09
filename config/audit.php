<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Audit log HMAC signing key
    |--------------------------------------------------------------------------
    |
    | Signs rows written to audit_logs (via sa_audit_signatures) so tampering
    | with a row after the fact is detectable. Used today for Super Admin
    | impersonation events; also used by the auth-event audit trail.
    |
    */
    'hmac_key' => env('AUDIT_LOG_HMAC_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | audit_logs retention (audit log plan Phase 4)
    |--------------------------------------------------------------------------
    |
    | Days to keep company audit_logs rows; `audit:prune` (daily) deletes older
    | ones with their HMAC signatures. Empty / 0 = keep forever (default).
    | Platform rows (no tenant) are never pruned here — the Super Admin panel
    | owns those.
    |
    */
    'retention_days' => (int) env('AUDIT_LOG_RETENTION_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Activity log — views & exports (audit log plan Phase 4)
    |--------------------------------------------------------------------------
    |
    | Global switch for App\Http\Middleware\LogActivity. Each company must ALSO
    | switch it on (Settings → Audit Log → "Record views & exports",
    | tenants.activity_log_enabled, default off). Rows older than
    | `activity_retention_days` are deleted daily by `activity:prune`.
    |
    */
    'activity_enabled' => (bool) env('ACTIVITY_LOG_ENABLED', true),
    'activity_retention_days' => max(1, (int) env('ACTIVITY_LOG_RETENTION_DAYS', 90)),

];
