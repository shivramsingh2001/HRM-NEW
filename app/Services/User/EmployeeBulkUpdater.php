<?php

namespace App\Services\User;

use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\Attendance\EmployeeAttendanceLocations;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\GroupCompanyException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Employee page → tick employees → one button per job field. Each call changes
 * one ACTION for several employees and nothing else (the single-employee form
 * would reset the fields left blank). Every employee is saved in their own
 * transaction, so one failure never undoes the others; saving through the model
 * and the head / location services writes the same audit log as a single edit.
 */
class EmployeeBulkUpdater
{
    /** action => plain column of user_job_details it sets, or null when it has its own method */
    public const ACTIONS = [
        'reporting_head' => null,
        'department' => 'department',
        'designation' => 'designation',
        'work_location' => null,
        'leave_types' => null,
        'joining_date' => null,
        'employment_type' => 'employment_type',
        'branch' => 'branch_id',
        'company' => null,
        'attendance_type' => 'attendance_type',
    ];

    public function __construct(private EmployeeReportingHeads $heads, private EmployeeAttendanceLocations $locations, private CompanyTransfers $transfers)
    {
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $data  validated by BulkUpdateEmployeesRequest
     * @return array{updated: list<array{user_id: int, name: string}>, unchanged: list<array{user_id: int, name: string}>, failed: list<array{user_id: int, name: string, reason: string}>}
     */
    public function update(string $action, array $userIds, array $data, User $actor): array
    {
        $result = ['updated' => [], 'unchanged' => [], 'failed' => []];
        $names = User::mine()->where('tenant_id', $actor->tenant_id)->whereIn('id', $userIds)->pluck('name', 'id');

        foreach ($userIds as $userId) {
            $row = ['user_id' => $userId, 'name' => (string) ($names[$userId] ?? '#'.$userId)];
            try {
                $changed = DB::transaction(fn () => $this->updateOne($action, $userId, $data, $actor));
                $result[$changed ? 'updated' : 'unchanged'][] = $row;
            } catch (BulkUpdateSkipped $e) {
                $result['failed'][] = $row + ['reason' => $e->getMessage()];
            } catch (Throwable $e) {
                report($e);
                $result['failed'][] = $row + ['reason' => 'Could not be updated (unexpected error).'];
            }
        }

        return $result;
    }

    /** @param array<string, mixed> $data */
    private function updateOne(string $action, int $userId, array $data, User $actor): bool
    {
        $user = User::where('tenant_id', $actor->tenant_id)->where('role', '!=', 'admin')->lockForUpdate()->find($userId)
            ?? throw new BulkUpdateSkipped('Employee not found.');
        if ($action === 'company') {
            return $this->setCompany($user, $data, $actor);
        }
        $job = UserJobDetail::firstOrNew(['user_id' => $user->id], ['tenant_id' => $user->tenant_id]);

        $listChanged = match ($action) {
            'reporting_head' => $this->setHeads($user, $job, $data),
            'work_location' => $this->setWorkLocation($user, $job, $data),
            'leave_types' => $this->setLeaveTypes($job, $data),
            'joining_date' => $this->setJoiningDate($job, $data),
            default => $this->setColumn($job, self::ACTIONS[$action], $data['value'] ?? null),
        };
        if (! $listChanged && ! $job->isDirty()) {
            return false;
        }
        $job->save();

        return true;
    }

    private function setColumn(UserJobDetail $job, string $column, mixed $value): bool
    {
        $job->setAttribute($column, $value);

        return false;
    }

    /**
     * A transfer to another group company, with its date and reason.
     *
     * @param  array<string, mixed>  $data
     */
    private function setCompany(User $user, array $data, User $actor): bool
    {
        try {
            return $this->transfers->move($user, (int) $data['value'], $data['transfer_date'] ?? null, $data['transfer_reason'] ?? null, (int) $actor->id);
        } catch (GroupCompanyException $e) {
            throw new BulkUpdateSkipped($e->getMessage());
        }
    }

    /** @param array<string, mixed> $data */
    private function setHeads(User $user, UserJobDetail $job, array $data): bool
    {
        $chosen = array_values(array_diff(array_map('intval', $data['heads']), [(int) $user->id]));
        if ($chosen === []) {
            throw new BulkUpdateSkipped('An employee cannot be their own reporting head.');
        }
        $saved = $this->heads->ids($user);
        $current = $saved ?: array_filter([(int) $job->getAttribute('reporting_head')]); // older rows have only the single head
        $wanted = $data['mode'] === 'add' ? array_values(array_unique([...$current, ...$chosen])) : $chosen;
        $changed = EmployeeReportingHeads::differs($saved, $wanted);
        $job->setAttribute('reporting_head', $changed ? $this->heads->sync($user, $wanted) : $wanted[0]);

        return $changed;
    }

    /**
     * Work type and / or attendance locations; whichever is not sent stays as it is.
     *
     * @param  array<string, mixed>  $data
     */
    private function setWorkLocation(User $user, UserJobDetail $job, array $data): bool
    {
        if (! empty($data['type'])) {
            $job->setAttribute('type', $data['type']);
        }
        $mode = $data['location_mode'] ?? 'keep';
        if ($mode === 'keep') {
            return false;
        }

        $current = $this->locations->allowedIds($user);
        $chosen = $mode === 'all' ? [] : array_map('intval', $data['locations']);
        if ($mode === 'add') {
            if ($current === []) {
                return false; // may already use every location; adding one would restrict them to it
            }
            $chosen = array_values(array_unique([...$current, ...$chosen]));
        }
        $changed = EmployeeReportingHeads::differs($current, $chosen);
        if ($changed) {
            $job->setAttribute('office_branch', $this->locations->sync($user, $chosen));
        }

        return $changed;
    }

    /** @param array<string, mixed> $data */
    private function setLeaveTypes(UserJobDetail $job, array $data): bool
    {
        $current = $job->assignedLeaveTypeIds();
        $chosen = array_map('intval', $data['leave_types']);
        $wanted = $data['mode'] === 'add' ? array_values(array_unique([...$current, ...$chosen])) : $chosen;
        if (array_diff($wanted, $current) !== [] || array_diff($current, $wanted) !== []) {
            $job->setAttribute('leave_assigned', json_encode($wanted));
        }

        return false;
    }

    /** @param array<string, mixed> $data */
    private function setJoiningDate(UserJobDetail $job, array $data): bool
    {
        $date = $data['dates'][$job->user_id] ?? $data['joining_date'] ?? throw new BulkUpdateSkipped('No joining date was entered.');
        if ($job->leaving_date && $date > substr((string) $job->leaving_date, 0, 10)) {
            throw new BulkUpdateSkipped('Joining date is after the leaving date.');
        }
        $job->setAttribute('joining_date', $date);

        return false;
    }
}
