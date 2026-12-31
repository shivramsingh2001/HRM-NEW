<?php

namespace App\Services\Leave;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\UserJobDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Leave Balance (Type-wise) report: one row per active employee, one column per
 * active leave type. A cell is the balance in days, or null ("NA") when the type
 * is not assigned to the employee (`user_job_details.leave_assigned`). A type that
 * was un-assigned but still has days left (or owed) shows those days, so no
 * balance is hidden. An assigned type with no balance row yet is 0.
 */
class LeaveBalanceMatrix
{
    public const NOT_ASSIGNED = 'NA';

    /**
     * The leave types shown as columns (one when the filter picks a type).
     *
     * @return Collection<int, LeaveType>
     */
    public function types(?int $leaveTypeId = null): Collection
    {
        return LeaveType::where('status', 1)
            ->when($leaveTypeId, fn ($q) => $q->where('id', $leaveTypeId))
            ->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Active employees matching the filters, A–Z.
     *
     * @param  int[]|null  $userIds  null = the whole company
     * @param  array{department_id?: mixed, branch_id?: mixed, search?: mixed}  $filters
     * @return Builder<User>
     */
    public function employees(int $tenantId, ?array $userIds, array $filters): Builder
    {
        $query = User::query()
            ->leftJoin('user_job_details as ujd', 'ujd.user_id', '=', 'users.id')
            ->leftJoin('departments as d', 'd.id', '=', 'ujd.department')
            ->leftJoin('designations as des', 'des.id', '=', 'ujd.designation')
            ->leftJoin('company_branches as cb', 'cb.id', '=', 'ujd.branch_id')
            ->where('users.tenant_id', $tenantId)
            ->where('users.status', 1)
            ->where('users.role', '!=', 'admin')
            ->when($userIds !== null, fn ($q) => $q->whereIn('users.id', $userIds))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('ujd.department', (int) $id))
            ->when($filters['branch_id'] ?? null, fn ($q, $id) => $q->where('ujd.branch_id', (int) $id));

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.employee_id', 'like', "%{$search}%")
                ->orWhere('users.email', 'like', "%{$search}%"));
        }

        return $query->orderBy('users.name')->orderBy('users.id')
            ->select(['users.id', 'users.name', 'users.employee_id', 'users.email',
                'd.name as department', 'des.name as designation', 'cb.name as branch']);
    }

    /**
     * @param  int[]  $userIds
     * @param  int[]  $typeIds
     * @return array<int, array<int, float|null>> user id => [leave type id => days, null = not assigned]
     */
    public function cells(array $userIds, array $typeIds): array
    {
        $assigned = [];
        $balances = [];
        foreach (array_chunk($userIds, 1000) as $ids) {
            foreach (UserJobDetail::whereIn('user_id', $ids)->get(['id', 'user_id', 'leave_assigned']) as $job) {
                $assigned[(int) $job->user_id] = $job->assignedLeaveTypeIds();
            }
            foreach (LeaveBalance::whereIn('user_id', $ids)->whereIn('leave_type_id', $typeIds)->get(['user_id', 'leave_type_id', 'balance']) as $b) {
                $balances[(int) $b->user_id][(int) $b->leave_type_id] = ($balances[(int) $b->user_id][(int) $b->leave_type_id] ?? 0.0) + (float) $b->balance;
            }
        }

        $out = [];
        foreach ($userIds as $userId) {
            $out[$userId] = [];
            foreach ($typeIds as $typeId) {
                $days = $balances[$userId][$typeId] ?? 0.0;
                $out[$userId][$typeId] = $days == 0.0 && ! in_array($typeId, $assigned[$userId] ?? [], true) ? null : $days;
            }
        }

        return $out;
    }
}
