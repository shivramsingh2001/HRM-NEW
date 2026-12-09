<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePenaltyFromLeaveRequest;
use App\Models\AttendancePolicy;
use App\Services\Attendance\PolicyResolver;
use Illuminate\Support\Facades\Auth;

/**
 * "Penalty from leave" card on the Company Policies page (half-day plan
 * Phase 3): late / early / short-hours half days are paid from leave balance
 * first, in the chosen leave-type order. Saved like every other
 * attendance_policies card (today's row, other fields carried forward);
 * applied by PenaltySettlementService before payroll is generated.
 */
class PenaltyFromLeaveSettingsController extends Controller
{
    public function update(UpdatePenaltyFromLeaveRequest $request, PolicyResolver $resolver)
    {
        $tenantId = (int) Auth::user()->tenant_id;
        $effectiveFrom = now()->format('Y-m-d');
        $current = $resolver->forTenantDate($tenantId, $effectiveFrom);

        AttendancePolicy::updateOrCreate(
            ['tenant_id' => $tenantId, 'effective_from' => $effectiveFrom],
            array_merge($current->toPersistableArray(), $request->validated(), ['created_by' => Auth::id()])
        );

        $resolver->forget();

        return back()->with('success', $request->boolean('penalty_from_leave')
            ? 'Penalty from leave is on. Penalty half days are paid from leave balance when payroll is generated.'
            : 'Penalty from leave is off.');
    }
}
