<?php

namespace App\Services\Finance;

use App\Models\FinanceMember;
use App\Models\User;
use App\Services\FeatureService;

/**
 * Who may do what in Finance. The single answer for the `finance:` route
 * middleware, the menu and the finance services.
 *
 *  - Off entirely unless the company has the `finance_module` feature.
 *  - Admin: everything (backup for the finance manager).
 *  - Finance Manager: everything except the company's finance settings.
 *  - Finance Employee: always `access` + `view_expense`; salary, settling and
 *    export only when switched on for them; `view_payments` (Payment History)
 *    comes with either settling or export. Never `assign`, `reverse` or `pay_direct`.
 *  - Anyone else, HR included: nothing. HR prepares salaries, so finance access
 *    also stops working if a finance member's role becomes HR.
 */
class FinanceAccess
{
    public const ABILITIES = ['access', 'view_expense', 'view_salary', 'settle', 'export', 'view_payments', 'assign', 'reverse', 'pay_direct', 'manage_team', 'settings'];

    /** Roles finance access can be added to. */
    public const ELIGIBLE_ROLES = ['employee', 'manager'];

    public function __construct(private FeatureService $features)
    {
    }

    public function enabled(?int $tenantId): bool
    {
        return $tenantId && $this->features->enabled($tenantId, 'finance_module');
    }

    public function can(?User $user, string $ability): bool
    {
        if (! in_array($ability, self::ABILITIES, true)) {
            throw new \InvalidArgumentException("Unknown finance ability [{$ability}].");
        }
        if (! $user || ! $this->enabled((int) $user->tenant_id)) {
            return false;
        }
        if ($user->role === 'admin') {
            return true;
        }

        $member = $this->member($user);
        if (! $member) {
            return false;
        }
        if ($member->level === FinanceMember::MANAGER) {
            return $ability !== 'settings';
        }

        return match ($ability) {
            'access', 'view_expense' => true,
            'view_salary' => $member->can_view_salary,
            'settle' => $member->can_settle,
            'export' => $member->can_export,
            'view_payments' => $member->can_settle || $member->can_export,
            default => false,
        };
    }

    /** The user's working finance row, or null. */
    public function member(User $user): ?FinanceMember
    {
        if (! in_array($user->role, self::ELIGIBLE_ROLES, true)) {
            return null;
        }

        return FinanceMember::where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)->where('status', 'active')->first();
    }
}
