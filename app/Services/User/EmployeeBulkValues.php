<?php

namespace App\Services\User;

use App\Models\AttendanceLocation;
use App\Models\CompanyBranch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\Attendance\AttendanceMethods;
use App\Services\Company\EmployeeCompany;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** What the chosen employees have now, shown in the bulk edit popup before a change. */
class EmployeeBulkValues
{
    public function __construct(private EmployeeCompany $companies)
    {
    }

    /**
     * @param  list<int>  $userIds
     * @return list<array{user_id: int, name: string, employee_id: ?string, email: ?string, current: string, date: ?string}>
     */
    public function for(string $action, array $userIds, int $tenantId): array
    {
        $users = User::mine()->where('tenant_id', $tenantId)->where('role', '!=', 'admin')->whereIn('id', $userIds)
            ->with(['reportingHeads', 'attendanceLocations'])->orderBy('name')->get();
        $jobs = UserJobDetail::where('tenant_id', $tenantId)->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');
        $names = $this->names($action, $tenantId);

        return $users->map(fn (User $user) => [
            'user_id' => (int) $user->id,
            'name' => (string) $user->name,
            'employee_id' => $user->employee_id,
            'email' => $user->email,
            'current' => $this->text($action, $user, $jobs[$user->id] ?? null, $names) ?: 'Not set',
            'date' => $action === 'joining_date' && isset($jobs[$user->id]->joining_date) ? substr((string) $jobs[$user->id]->joining_date, 0, 10) : null,
        ])->values()->all();
    }

    /** @return Collection<int, string> id => name */
    private function names(string $action, int $tenantId): Collection
    {
        $of = fn (string $model) => $model::query()->where('tenant_id', $tenantId)->pluck('name', 'id');

        return match ($action) {
            'reporting_head' => $of(User::class),
            'department' => $of(Department::class),
            'designation' => $of(Designation::class),
            'work_location' => $of(AttendanceLocation::class),
            'leave_types' => $of(LeaveType::class),
            'branch' => $of(CompanyBranch::class),
            default => collect(),
        };
    }

    /** @param Collection<int, string> $names */
    private function text(string $action, User $user, ?UserJobDetail $job, Collection $names): string
    {
        $list = fn (iterable $ids) => collect($ids)->map(fn ($id) => $names[(int) $id] ?? null)->filter()->implode(', ');
        $single = fn (string $column) => $list([(int) $job?->getAttribute($column)]);
        if ($action === 'company') {
            return $this->companies->nameOf($job?->getAttribute('company_id')); // nobody is without one
        }
        if (! $job) {
            return '';
        }

        return match ($action) {
            'reporting_head' => $list($user->reportingHeads->sortByDesc(fn ($h) => (bool) $h->pivot->is_primary)->pluck('id')) ?: $single('reporting_head'),
            'department', 'designation' => $single($action),
            'branch' => $single('branch_id'),
            'work_location' => ucfirst((string) $job->type).' · '.($list($user->attendanceLocations->pluck('id')) ?: ($single('office_branch') ?: 'All Locations')),
            'leave_types' => $list($job->assignedLeaveTypeIds()),
            'joining_date' => $job->joining_date ? Carbon::parse($job->joining_date)->format('d M Y') : '',
            'employment_type' => ucfirst((string) $job->employment_type),
            'attendance_type' => AttendanceMethods::LABELS[$job->attendance_type] ?? '',
            default => '',
        };
    }
}
