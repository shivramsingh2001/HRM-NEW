<?php

namespace App\Traits;

use App\Services\Audit\AuditContext;
use App\Services\AuditLogger;
use Illuminate\Support\Str;

/**
 * Audit log Phase 1 — field-level change history for an Eloquent model.
 *
 * Add `use Auditable;` to a model and every created / updated / deleted (and
 * restored, for SoftDeletes models) event writes one audit_logs row through
 * AuditLogger, holding only the fields that really changed:
 *   old_values {"type":"office"}  →  new_values {"type":"field"}
 *
 * action      = "{module}.{event}", e.g. "employee.updated"
 * entity_type = the model's table, entity_id = its key
 * subject_user_id = the employee the row is about (User → its id, else user_id)
 *
 * Optional per-model settings (plain properties on the model):
 *   protected array  $auditExclude = ['last_seen_at'];   // never recorded
 *   protected array  $auditMask    = ['account_number'];  // stored as ••••1234
 *   protected string $auditModule  = 'employee';          // action prefix
 * Or override auditSubjectUserId() for models that point at the employee differently.
 *
 * Secrets (password, tokens, OTP …) are never stored: a change shows as "[hidden]".
 * Timestamps alone never make a row, and saves where nothing really changed
 * (1 vs "1", "10.50" vs 10.5, "" vs null) are skipped.
 *
 * Only Eloquent saves fire model events — query-builder writes (where()->update(),
 * DB::table()) must call AuditLogger::record() themselves (Phase 2 wires those).
 */
trait Auditable
{
    /** Fields recorded as changed but never with their value. */
    private static array $auditSecretFields = [
        'password', 'remember_token', 'api_token', 'last_login_token', 'fcm_token', 'device_token',
        'otp', 'otp_code', 'two_factor_secret', 'two_factor_recovery_codes', 'secret', 'push_token',
    ];

    /** Fields that never make or appear in a row on their own. */
    private static array $auditIgnoredFields = ['created_at', 'updated_at', 'deleted_at', 'last_login_at', 'last_seen_at'];

    protected static function bootAuditable(): void
    {
        static::created(fn ($model) => $model->writeAudit('created', [], $model->auditValues($model->getAttributes())));

        static::updated(function ($model) {
            $old = [];
            $new = [];
            foreach (array_keys($model->getChanges()) as $key) {
                $before = $model->getRawOriginal($key);
                $after = $model->getAttributes()[$key] ?? null;
                if (self::auditSame($before, $after)) {
                    continue;
                }
                $old[$key] = $before;
                $new[$key] = $after;
            }
            $old = $model->auditValues($old, true);
            $new = $model->auditValues($new, true);
            if ($new || $old) {
                $model->writeAudit('updated', $old, $new);
            }
        });

        static::deleted(fn ($model) => $model->writeAudit('deleted', $model->auditValues($model->getRawOriginal()), []));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($model) => $model->writeAudit('restored', [], ['deleted_at' => null]));
        }
    }

    /** The employee this row is about (for Employee 360 history and "changes to X"). */
    public function auditSubjectUserId(): ?int
    {
        if ($this instanceof \App\Models\User) {
            return $this->getKey() ? (int) $this->getKey() : null;
        }
        $userId = $this->getAttributes()['user_id'] ?? null;

        return $userId !== null ? (int) $userId : null;
    }

    public function auditModule(): string
    {
        return $this->auditSetting('auditModule', Str::snake(class_basename($this)));
    }

    /** A per-model setting property ($auditModule / $auditExclude / $auditMask) or its default. */
    private function auditSetting(string $name, mixed $default): mixed
    {
        return property_exists($this, $name) ? $this->{$name} : $default;
    }

    /**
     * Drop ignored/excluded fields, hide secrets, mask sensitive values, trim long text.
     *
     * @param  array<string,mixed>  $values
     * @return array<string,mixed>
     */
    protected function auditValues(array $values, bool $keepEmpty = false): array
    {
        $exclude = array_merge(self::$auditIgnoredFields, $this->auditSetting('auditExclude', []));
        $mask = $this->auditSetting('auditMask', []);
        $out = [];
        foreach ($values as $key => $value) {
            if (in_array($key, $exclude, true) || (! $keepEmpty && ($value === null || $value === ''))) {
                continue;
            }
            if (in_array($key, self::$auditSecretFields, true) || in_array($key, $this->getHidden(), true)) {
                $out[$key] = '[hidden]';
            } elseif (in_array($key, $mask, true)) {
                $out[$key] = self::auditMaskValue($value);
            } elseif (is_string($value) && mb_strlen($value) > 2000) {
                $out[$key] = mb_substr($value, 0, 2000).'…';
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    protected function writeAudit(string $event, array $old, array $new): void
    {
        $context = app(AuditContext::class);
        if ($context->isMuted()) {
            return;
        }
        $tenantId = $this->getAttributes()['tenant_id'] ?? $this->getRawOriginal('tenant_id') ?? $context->currentTenantId();

        $userId = $context->currentUserId(); // AuditLogger turns this into super_admin_impersonating when needed
        app(AuditLogger::class)->record(
            $userId !== null ? 'tenant_user' : 'system',
            $userId,
            $tenantId !== null ? (int) $tenantId : null,
            $this->auditModule().'.'.$event,
            $this->getTable(),
            $this->getKey() !== null ? (int) $this->getKey() : null,
            $old,
            $new,
            ['subject_user_id' => $this->auditSubjectUserId()],
        );
    }

    /** "1" vs 1, "10.50" vs 10.5, "" vs null, same date with / without time → no real change. */
    private static function auditSame(mixed $a, mixed $b): bool
    {
        $norm = function ($v) {
            if ($v === null || $v === '') {
                return null;
            }
            if (is_bool($v)) {
                return (string) (int) $v;
            }
            if (is_numeric($v)) {
                return (string) (0 + $v);
            }
            $v = trim((string) $v);

            return preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/', $v) ? substr($v, 0, 10) : $v;
        };

        return $norm($a) === $norm($b);
    }

    private static function auditMaskValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = (string) $value;

        return mb_strlen($value) <= 4 ? '••••' : '••••'.mb_substr($value, -4);
    }
}
