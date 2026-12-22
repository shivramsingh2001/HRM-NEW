<?php

namespace App\Services\User;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Employee IDs — the single place for generating and checking them.
 *
 * Auto IDs (prefix + padded user id, e.g. SH000123) are used by the web "Add Employee" wizard,
 * Import Employees, recruitment onboarding (EmployeeProvisioningService) and biometric auto-create.
 * Since 2026-12-16 a company can also type its own IDs (tenants.employee_id_mode = 'manual');
 * every screen that saves a typed ID checks it with rules() / formatError() / isAvailable().
 *
 * IDs are unique across ALL companies (index users_employee_id_unique; per company only between
 * 2026-12-16 and 2026-12-22). The column collation is case-insensitive, so "abc-1" and "ABC-1" are the same ID. The internal users.id never changes —
 * attendance, payroll, leave, biometric punches … all link by it, not by the employee ID.
 */
class EmployeeIdService
{
    public const MODE_AUTO = 'auto';

    public const MODE_MANUAL = 'manual';

    public const MAX_LENGTH = 20;

    /** 1–20 characters: letters, numbers, - _ / ; starts with a letter or number. */
    public const PATTERN = '/^[A-Za-z0-9][A-Za-z0-9\-_\/]{0,19}$/';

    public const FORMAT_MESSAGE = 'Employee ID can have up to 20 letters, numbers, - _ or /, and must start with a letter or number.';

    /**
     * The company's auto ID for this user; never one already taken in any company (a typed ID
     * can equal the auto pattern) — then "-1", "-2", … is added.
     */
    public static function generate(int $tenantId, int $userId): string
    {
        $padding = (int) config('employee_id.padding_length', 6);
        $base = static::prefixFor($tenantId) . str_pad((string) $userId, $padding, '0', STR_PAD_LEFT);

        $id = $base;
        for ($n = 1; ! static::isAvailable($tenantId, $id, $userId); $n++) {
            $id = $base . '-' . $n;
        }

        return $id;
    }

    public static function prefixFor(int $tenantId): string
    {
        $prefix = strtoupper(trim((string) Tenant::whereKey($tenantId)->value('employee_id_prefix')));

        return $prefix !== '' ? $prefix : strtoupper((string) config('employee_id.default_prefix', 'SH'));
    }

    /** 'auto' (default) or 'manual' — does the company type its employee IDs? */
    public static function modeFor(int $tenantId): string
    {
        $mode = (string) Tenant::whereKey($tenantId)->value('employee_id_mode');

        return $mode === self::MODE_MANUAL ? self::MODE_MANUAL : self::MODE_AUTO;
    }

    public static function isManual(int $tenantId): bool
    {
        return static::modeFor($tenantId) === self::MODE_MANUAL;
    }

    /** Trimmed ID as typed (case kept). */
    public static function normalize(?string $id): string
    {
        return trim((string) $id);
    }

    /** Null when the format is fine, else the message to show. */
    public static function formatError(?string $id): ?string
    {
        return preg_match(self::PATTERN, static::normalize($id)) ? null : self::FORMAT_MESSAGE;
    }

    /**
     * The employee — in ANY company — who already has this ID (id, name, tenant_id), ignoring
     * $ignoreUserId (the employee being edited). Case-insensitive, like the unique index.
     * $tenantId is the asking company (kept for the callers; problem() uses it for the message).
     */
    public static function holder(int $tenantId, string $id, ?int $ignoreUserId = null): ?object
    {
        $id = static::normalize($id);
        if ($id === '') {
            return null;
        }

        // across every company on purpose (one ID = one person on the platform), so no tenant filter
        return DB::table('users')
            ->where('employee_id', $id)
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->first(['id', 'name', 'employee_id', 'tenant_id']);
    }

    public static function isAvailable(int $tenantId, string $id, ?int $ignoreUserId = null): bool
    {
        return static::holder($tenantId, $id, $ignoreUserId) === null;
    }

    /**
     * Null when the ID can be used, else why not: "… already used by Ravi Kumar." inside the company,
     * "… already used in another company." otherwise (another company's people are never named).
     */
    public static function problem(int $tenantId, ?string $id, ?int $ignoreUserId = null): ?string
    {
        $id = static::normalize($id);
        if ($error = static::formatError($id)) {
            return $error;
        }
        $holder = static::holder($tenantId, $id, $ignoreUserId);

        if (! $holder) {
            return null;
        }

        return (int) $holder->tenant_id === $tenantId
            ? "Employee ID {$id} is already used by {$holder->name}."
            : "Employee ID {$id} is already used in another company.";
    }

    /**
     * Give a saved employee their ID: the typed one when given (already validated with rules()),
     * else keep the current one, else the company's auto ID. Saves and returns the final ID.
     */
    public static function assign(\App\Models\User $user, ?string $typed): string
    {
        $typed = static::normalize($typed);
        if ($typed !== '') {
            $user->employee_id = $typed;
        } elseif (static::normalize($user->employee_id) === '') {
            $user->employee_id = static::generate((int) $user->tenant_id, (int) $user->id);
        }
        if ($user->isDirty('employee_id')) {
            $user->save();
        }

        return (string) $user->employee_id;
    }

    /**
     * Laravel rules for a typed employee ID field: format + not used in any company.
     *
     * @return array<int, mixed>
     */
    public static function rules(int $tenantId, ?int $ignoreUserId = null, bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            'max:' . self::MAX_LENGTH,
            function (string $attribute, mixed $value, \Closure $fail) use ($tenantId, $ignoreUserId) {
                if (static::normalize((string) $value) === '') {
                    return;
                }
                if ($problem = static::problem($tenantId, (string) $value, $ignoreUserId)) {
                    $fail($problem);
                }
            },
        ];
    }
}
