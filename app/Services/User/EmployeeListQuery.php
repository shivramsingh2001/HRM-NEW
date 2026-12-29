<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\Company\EmployeeCompany;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which employees the Employee page (/employee) shows for its filters. Shared by
 * the list and "select all matching", so the two can never disagree.
 */
class EmployeeListQuery
{
    public const FILTERS = ['search', 'department', 'designation', 'role', 'status', 'attendance_type', 'company', 'user_id'];

    public function __construct(private EmployeeCompany $companies)
    {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<User> joined with user_job_details, departments and designations; admins left out
     */
    public function build(array $filters): Builder
    {
        $filled = fn (string $key) => ! empty($filters[$key]) ? $filters[$key] : null;
        $given = fn (string $key) => ($filters[$key] ?? '') !== '' ? $filters[$key] : null; // status "0" is a filter too

        return User::mine()->leftJoin('user_job_details', 'users.id', '=', 'user_job_details.user_id')
            ->leftJoin('departments', 'user_job_details.department', '=', 'departments.id')
            ->leftJoin('designations', 'user_job_details.designation', '=', 'designations.id')
            ->where('users.role', '!=', 'admin')
            ->when($filled('search'), fn ($query, $search) => $query->where(function ($q) use ($search) {
                foreach (['users.name', 'users.email', 'users.employee_id', 'users.contact', 'designations.name', 'departments.name'] as $column) {
                    $q->orWhere($column, 'LIKE', "%{$search}%");
                }
            }))
            ->when($filled('department'), fn ($q, $id) => $q->where('user_job_details.department', $id))
            ->when($filled('designation'), fn ($q, $id) => $q->where('user_job_details.designation', $id))
            ->when($filled('role'), fn ($q, $role) => $q->where('users.role', $role))
            ->when($given('status') !== null, fn ($q) => $q->where('users.status', $filters['status']))
            ->when($filled('attendance_type'), fn ($query, $type) => $query->where(fn ($q) => $q->where('user_job_details.attendance_type', $type)
                ->when($type === 'manual_attendance', fn ($q) => $q->orWhereNull('user_job_details.attendance_type')))) // no job row yet = the default, as the list shows
            ->when($filled('company') && $this->companies->enabled(), fn ($q) => $this->companies->limit($q, (int) $filters['company']))
            ->when($given('user_id') !== null, fn ($q) => $q->where('users.id', $filters['user_id']))
            ->orderBy('users.name', 'ASC');
    }
}
