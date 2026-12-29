<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AttendanceLocation;
use App\Services\Company\CompanyAccess;
use App\Services\Company\EmployeeCompany;
use Illuminate\Http\Request;

/**
 * The employee filters every attendance report offers — Company (Group Companies
 * feature only), Branch, Department, Designation, Attendance Location — applied the
 * same way everywhere. Dropdowns: resources/views/client/report/partials/employee-filters.blade.php.
 *
 * Query params (both spellings accepted, since older reports use either):
 *   company, branch_id, department|department_id, designation|designation_id, location_id
 * location_id = attendance_locations.id: employees who have it assigned, primary or additional.
 */
trait FiltersReportEmployees
{
    /** Filter values from the request, normalised to ints (null when not set). */
    protected function reportEmployeeFilters(Request $request): array
    {
        $int = fn ($v) => ($v === null || $v === '') ? null : (int) $v;

        return [
            'company' => app(EmployeeCompany::class)->picked($request->query('company')),
            'branch_id' => $int($request->query('branch_id')),
            'department' => $int($request->query('department', $request->query('department_id'))),
            'designation' => $int($request->query('designation', $request->query('designation_id'))),
            'location_id' => $int($request->query('location_id')),
        ];
    }

    /**
     * Apply the filters to a query that has user_job_details joined.
     * $jobAlias is that join's alias ('uj' in most reports).
     */
    protected function applyReportEmployeeFilters($query, Request $request, string $jobAlias = 'uj')
    {
        $f = $this->reportEmployeeFilters($request);

        app(CompanyAccess::class)->limit($query, "{$jobAlias}.user_id", true); // HR limited to some group companies

        return app(EmployeeCompany::class)->onlyStored($query, "{$jobAlias}.company_id", $f['company'])
            ->when($f['branch_id'] !== null, fn ($q) => $q->where("{$jobAlias}.branch_id", $f['branch_id']))
            ->when($f['department'] !== null, fn ($q) => $q->where("{$jobAlias}.department", $f['department']))
            ->when($f['designation'] !== null, fn ($q) => $q->where("{$jobAlias}.designation", $f['designation']))
            ->when($f['location_id'] !== null, fn ($q) => AttendanceLocation::whereAssigned($q, $f['location_id'], $jobAlias));
    }

    /** Same filters for an Eloquent User query (whereHas on jobDetails). */
    protected function applyReportEmployeeFiltersToUsers($userQuery, Request $request)
    {
        $f = $this->reportEmployeeFilters($request);
        app(EmployeeCompany::class)->only($userQuery, 'users.id', $f['company']);
        unset($f['company']);
        if (array_filter($f, fn ($v) => $v !== null) === []) {
            return $userQuery;
        }

        return $userQuery->whereHas('jobDetails', fn ($q) => $q
            ->when($f['branch_id'] !== null, fn ($j) => $j->where('branch_id', $f['branch_id']))
            ->when($f['department'] !== null, fn ($j) => $j->where('department', $f['department']))
            ->when($f['designation'] !== null, fn ($j) => $j->where('designation', $f['designation']))
            ->when($f['location_id'] !== null, fn ($j) => AttendanceLocation::whereAssigned($j, $f['location_id'])));
    }
}
