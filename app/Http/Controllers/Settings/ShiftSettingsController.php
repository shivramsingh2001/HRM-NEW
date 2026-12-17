<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateShiftSettingsRequest;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FeatureService;
use App\Services\Shift\CompanyWeekOffService;
use App\Support\ShiftWindow;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ShiftSettingsController extends Controller
{
    public function __construct(private FeatureService $features, private CompanyWeekOffService $weekOffs)
    {
    }

    /**
     * Show the per-tenant shift settings page.
     */
    public function index()
    {
        $tenant = Tenant::findOrFail(Auth::user()->tenant_id);

        $defaultShift = $tenant->default_shift_id
            ? Shift::withoutGlobalScopes()->where('tenant_id', $tenant->id)->find($tenant->default_shift_id)
            : null;

        $activeShiftsCount = Shift::where('tenant_id', $tenant->id)->where('status', 1)->count();
        $employeeCount = User::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('status', 1)->count();
        $assignedThisMonth = DB::table('user_shifts')
            ->where('tenant_id', $tenant->id)
            ->whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->count();

        return view('client.shift.settings', [
            'tenant' => $tenant,
            'defaultShift' => $defaultShift,
            'weekdays' => UpdateShiftSettingsRequest::WEEKDAYS,
            'weekoffConfig' => CompanyWeekOffService::forTenant($tenant),
            'activeShiftsCount' => $activeShiftsCount,
            'employeeCount' => $employeeCount,
            'assignedThisMonth' => $assignedThisMonth,
            'canFixed' => $this->features->enabledForCurrentTenant('fixed_shift'),
            'canCustom' => $this->features->enabledForCurrentTenant('custom_shift'),
        ]);
    }

    /**
     * Persist the custom-shifts toggle and, when it is off, the fixed company
     * shift + the company-wide weekly offs.
     */
    public function update(UpdateShiftSettingsRequest $request)
    {
        $tenant = Tenant::findOrFail(Auth::user()->tenant_id);
        $enabled = $request->boolean('custom_shifts_enabled');

        $requiredFeature = $enabled ? 'custom_shift' : 'fixed_shift';
        if (! $this->features->enabledForCurrentTenant($requiredFeature)) {
            return back()->with('error', $enabled
                ? 'Custom shifts are not included in your plan.'
                : 'Fixed shift management is not included in your plan.');
        }

        DB::transaction(function () use ($request, $tenant, $enabled) {
            if (!$enabled) {
                $shift = $this->upsertDefaultShift($request, $tenant);
                $tenant->default_shift_id = $shift->id;

                // e.g. every Sunday + Saturday in the 2nd & 4th week; changes apply from tomorrow.
                $config = CompanyWeekOffService::config(array_values($request->input('weekoff_days', [])), (array) $request->input('weekoff_weeks', []));
                $tenant->default_weekoff_days = array_keys($config);
                $tenant->default_weekoff_weeks = CompanyWeekOffService::weeksForStorage($config);
                $this->weekOffs->applyToCompany($tenant->id, $config, (int) Auth::id());
            }

            $tenant->custom_shifts_enabled = $enabled;
            $tenant->save();
        });

        return back()->with(
            'success',
            $enabled
                ? 'Custom shifts enabled. Manage shifts and assignments from the Shifts screen.'
                : 'Shift settings saved. The whole company now runs on the fixed shift; week-off changes apply from tomorrow.'
        );
    }

    /**
     * Update the tenant's single fixed shift row, creating it the first time.
     */
    private function upsertDefaultShift(UpdateShiftSettingsRequest $request, Tenant $tenant): Shift
    {
        $start = $request->input('start_time');
        $end = $request->input('end_time');
        $grace = (int) ($request->input('grace_minutes') ?? 0);
        $break = (int) ($request->input('break_time') ?? 0);

        $overnight = $request->boolean('is_overnight');
        $totalHours = ShiftWindow::workingHours($start, $end, $break, $overnight);

        $shift = $tenant->default_shift_id
            ? Shift::withoutGlobalScopes()->where('tenant_id', $tenant->id)->find($tenant->default_shift_id)
            : null;

        $attrs = [
            'name' => $shift->name ?? 'Company Hours',
            'start_time' => $start,
            'end_time' => $end,
            'is_overnight' => $overnight,
            'total_hours' => $totalHours,
            'grace_minutes' => $grace,
            'break_time' => $break,
            'status' => 1,
        ];

        if ($shift) {
            $shift->update($attrs);

            return $shift;
        }

        return Shift::create($attrs + ['created_by' => Auth::id(), 'tenant_id' => $tenant->id]);
    }
}
