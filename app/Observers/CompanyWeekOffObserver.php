<?php

namespace App\Observers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\TenantShiftResolver;
use App\Services\Shift\CompanyWeekOffService;

/**
 * A new (or re-activated) employee of a fixed-shift company gets the company
 * week-offs from Shift Settings. Before 2026-12-17 they were only written when
 * Shift Settings was saved, so an employee added later had no week-off at all.
 * Best-effort — never blocks a user save.
 */
class CompanyWeekOffObserver
{
    public function saved(User $user): void
    {
        if ((int) $user->status !== 1 || ! $user->tenant_id) {
            return;
        }
        if (! $user->wasRecentlyCreated && ! $user->wasChanged('status')) {
            return;
        }

        try {
            $tenantId = (int) $user->tenant_id;
            if (app(TenantShiftResolver::class)->isCustomShifts($tenantId)) {
                return; // custom shifts: week-offs come with each employee's shift
            }
            $tenant = Tenant::find($tenantId);
            if (! $tenant) {
                return;
            }
            app(CompanyWeekOffService::class)->applyToNewEmployee(
                $tenantId,
                (int) $user->id,
                CompanyWeekOffService::forTenant($tenant),
                (int) (auth()->id() ?? $user->id)
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
