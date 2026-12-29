<?php

namespace App\Services\Company;

use App\Models\EmployeeCompanyTransfer;
use App\Models\User;
use App\Models\UserJobDetail;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Moves an employee from one group company to another and keeps the history (date + reason).
 * Every change of `user_job_details.company_id` of an existing employee goes through move();
 * a new employee simply starts in a company. A payslip belongs to the company the employee was
 * in on the last day of its month (companyOn); payslips already made are never changed.
 */
class CompanyTransfers
{
    public const REASON_MAX = 255;

    public function __construct(private EmployeeCompany $companies, private CompanyAccess $access)
    {
    }

    /**
     * @param  string|null  $date  first day in the new company (Y-m-d); null = today
     * @return bool false when the employee is already in that company
     *
     * @throws GroupCompanyException
     */
    public function move(User $employee, int $companyId, ?string $date = null, ?string $reason = null, ?int $actorId = null): bool
    {
        return DB::transaction(function () use ($employee, $companyId, $date, $reason, $actorId) {
            User::whereKey($employee->id)->lockForUpdate()->value('id'); // two moves at once: one after the other
            $job = UserJobDetail::firstOrNew(['user_id' => $employee->id], ['tenant_id' => $employee->tenant_id]);
            $from = $this->companies->idOf($job->getAttribute('company_id'));
            if ($from === $companyId) {
                return false;
            }
            if ($problem = $this->problem($employee, $companyId, $date)) {
                throw new GroupCompanyException($problem);
            }
            $job->setAttribute('company_id', $companyId)->save();
            EmployeeCompanyTransfer::create([
                'tenant_id' => $employee->tenant_id, 'user_id' => $employee->id, 'from_company_id' => $from, 'to_company_id' => $companyId,
                'effective_date' => $date ?: today()->toDateString(), 'reason' => trim((string) $reason) ?: null, 'created_by' => $actorId,
            ]);
            $this->access->forget();

            return true;
        });
    }

    /** Why this move cannot be made, or null. */
    public function problem(User $employee, int $companyId, ?string $date): ?string
    {
        if (! $this->companies->choices()->has($companyId)) {
            return 'Choose an active company from the list.';
        }
        $date = $date ?: today()->toDateString();
        if ($date > today()->toDateString()) {
            return 'The transfer date cannot be in the future.';
        }
        $joined = substr((string) UserJobDetail::where('user_id', $employee->id)->value('joining_date'), 0, 10);
        if ($joined !== '' && $joined <= today()->toDateString() && $date < $joined) {
            return 'The transfer date is before the joining date ('.Carbon::parse($joined)->format('d M Y').').';
        }
        $last = $this->history((int) $employee->id)->first();
        if ($last && $date < $last->effective_date->toDateString()) {
            return 'The transfer date is before the last transfer ('.$last->effective_date->format('d M Y').').';
        }

        return null;
    }

    /** @return Collection<int, EmployeeCompanyTransfer> newest first */
    public function history(int $userId): Collection
    {
        return EmployeeCompanyTransfer::with('creator:id,name')->where('user_id', $userId)->orderByDesc('effective_date')->orderByDesc('id')->get();
    }

    /**
     * Takes back the last transfer (wrong date or company): the employee is in the previous company again.
     *
     * @throws GroupCompanyException
     */
    public function undo(User $employee, int $transferId): EmployeeCompanyTransfer
    {
        return DB::transaction(function () use ($employee, $transferId) {
            User::whereKey($employee->id)->lockForUpdate()->value('id');
            $last = $this->history((int) $employee->id)->first();
            if (! $last || (int) $last->id !== $transferId) {
                throw new GroupCompanyException('Only the last transfer can be undone. Reload the page.');
            }
            if (! $this->companies->choices()->has($last->from_company_id)) {
                throw new GroupCompanyException($this->companies->nameOf($last->from_company_id).' is not active, or you do not have access to it.');
            }
            UserJobDetail::where('user_id', $employee->id)->firstOrFail()->setAttribute('company_id', $last->from_company_id)->save();
            $last->delete();
            $this->access->forget();

            return $last;
        });
    }

    /** The stored company of an employee on a day: the one before the first later transfer, else today's. */
    public function companyOn(int $userId, string $date): ?int
    {
        $later = EmployeeCompanyTransfer::where('user_id', $userId)->where('effective_date', '>', $date)
            ->orderBy('effective_date')->orderBy('id')->value('from_company_id');
        $stored = $later ?? UserJobDetail::where('user_id', $userId)->value('company_id');

        return $stored === null ? null : (int) $stored;
    }

    /**
     * Transfers of several employees, oldest first, for companyOn() in a list or in the browser.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, list<array{date: string, from: int}>>
     */
    public function movesOf(array $userIds): array
    {
        $moves = [];
        $rows = EmployeeCompanyTransfer::whereIn('user_id', $userIds)->orderBy('effective_date')->orderBy('id')->get(['user_id', 'effective_date', 'from_company_id']);
        foreach ($rows as $row) {
            $moves[$row->user_id][] = ['date' => $row->effective_date->toDateString(), 'from' => $row->from_company_id];
        }

        return $moves;
    }

    /**
     * Those of $employees who were in the company on $date.
     *
     * @param  Collection<int, User>  $employees
     * @return Collection<int, User>
     */
    public function inCompanyOn(Collection $employees, int $companyId, string $date): Collection
    {
        $moves = $this->movesOf($employees->pluck('id')->all());
        $now = UserJobDetail::whereIn('user_id', $employees->pluck('id'))->pluck('company_id', 'user_id');

        return $employees->filter(function (User $employee) use ($moves, $now, $companyId, $date) {
            foreach ($moves[$employee->id] ?? [] as $move) {
                if ($move['date'] > $date) {
                    return $this->companies->idOf($move['from']) === $companyId;
                }
            }

            return $this->companies->idOf($now[$employee->id] ?? null) === $companyId;
        })->values();
    }
}
