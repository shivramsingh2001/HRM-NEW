<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateEmployeeIdSettingsRequest;
use App\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tenant-configurable employee ID prefix + mode (auto-generate / enter manually, 2026-12-16) (Basic Setup). Same single-value
 * shape as NoticePeriodSettingsController — only affects employee IDs
 * generated from here on; existing employees keep their current IDs.
 * The index page for this lives on WorkforceSettingsController (combined
 * with Notice Period); this controller now only handles the update.
 */
class EmployeeIdSettingsController extends Controller
{
    public function update(UpdateEmployeeIdSettingsRequest $request)
    {
        $tenant = Tenant::findOrFail(Auth::user()->tenant_id);

        DB::transaction(function () use ($request, $tenant) {
            $tenant->employee_id_prefix = strtoupper($request->string('employee_id_prefix'));
            if ($request->filled('employee_id_mode')) {
                $tenant->employee_id_mode = $request->string('employee_id_mode')->toString();
            }
            $tenant->save(); // Tenant is Auditable: prefix / mode changes land in the audit log
        });

        return back()->with('success', 'Employee ID format updated. It applies to employees added from now on — existing IDs are not changed.');
    }
}
