<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDayRequestSettingsRequest;
use App\Models\AttendancePolicy;
use App\Services\Attendance\PolicyResolver;
use Illuminate\Support\Facades\Auth;

/**
 * "Late waiver & short leave" card on the Company Policies page (half-day plan
 * Phase 6): whether employees may ask to excuse a late / early day, or for a
 * short leave (permission), and the monthly limits. Saved like every other
 * attendance_policies card (today's row, other fields carried forward);
 * requests are handled by DayRequestService.
 */
class DayRequestSettingsController extends Controller
{
    public function update(UpdateDayRequestSettingsRequest $request, PolicyResolver $resolver)
    {
        $tenantId = (int) Auth::user()->tenant_id;
        $effectiveFrom = now()->format('Y-m-d');
        $current = $resolver->forTenantDate($tenantId, $effectiveFrom);

        AttendancePolicy::updateOrCreate(
            ['tenant_id' => $tenantId, 'effective_from' => $effectiveFrom],
            array_merge($current->toPersistableArray(), $request->validated(), ['created_by' => Auth::id()])
        );

        $resolver->forget();

        return back()->with('success', 'Late waiver & short leave settings saved.');
    }
}
