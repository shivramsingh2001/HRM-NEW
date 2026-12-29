<?php

namespace App\Services\User;

use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\EmployeeCompany;
use App\Services\Company\GroupCompanyException;
use App\Services\FeatureService;
use App\Services\RbacService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Department, designation, branch and group company detail pages: who is in it, who can be added, and
 * removing one person. Adding is the ordinary bulk update (EmployeeBulkUpdater).
 * An employee has one of each, so adding moves them. Everyone is always in some
 * company (EmployeeCompany), so removing from a company moves back to the main one.
 */
class OrgGroupMembers
{
    /** field => its column in user_job_details */
    public const FIELDS = ['department' => 'department', 'designation' => 'designation', 'branch' => 'branch_id', 'company' => 'company_id'];

    public function __construct(private EmployeeBulkValues $values, private EmployeeCompany $companies, private CompanyTransfers $transfers)
    {
    }

    /** @return Collection<int, User> active people in it, A–Z, each with `head_names` (reporting heads, main one first) */
    public function members(string $field, int $groupId): Collection
    {
        $users = $this->withJobs($this->limit(User::mine()->where('status', 1), $field, $groupId, true)->orderBy('name')->get());
        $ids = array_values($users->map(fn (User $user) => (int) $user->id)->all());
        $heads = array_column($ids ? $this->values->for('reporting_head', $ids, (int) $users->first()?->tenant_id) : [], 'current', 'user_id');

        return $users->each(fn (User $user) => $user->setAttribute('head_names', $heads[$user->id] ?? 'Not set'));
    }

    /** @return Collection<int, User> active employees who are not in it, with what they have now */
    public function candidates(string $field, int $groupId): Collection
    {
        $users = $this->withJobs($this->limit(User::mine()->where('status', 1)->where('role', '!=', 'admin'), $field, $groupId, false)->orderBy('name')->get());
        if ($field === 'company') {
            $users->each(fn (User $user) => $user->setAttribute('company_now', $this->companies->nameOf(data_get($user, 'jobDetails.company_id'))));
        }

        return $users;
    }

    /**
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    private function limit(Builder $users, string $field, int $groupId, bool $inside): Builder
    {
        if ($field === 'company') {
            return $this->companies->limit($users->where('role', '!=', 'admin'), $groupId, $inside);
        }

        return $users->whereIn('id', UserJobDetail::where(self::FIELDS[$field], $groupId)->whereNotNull('user_id')->select('user_id'), 'and', ! $inside);
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function withJobs(Collection $users): Collection
    {
        $jobs = UserJobDetail::with(['Designation', 'Department', 'branch'])->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');

        return $users->each(fn (User $user) => $user->setRelation('jobDetails', $jobs->get($user->id)));
    }

    /** The branch page's Add / Remove: admin or HR with the branch permission, in a plan with branches. */
    public function canManageBranches(User $user): bool
    {
        return in_array($user->role, ['admin', 'hr'], true)
            && app(FeatureService::class)->enabledForCurrentTenant('branches')
            && app(RbacService::class)->can($user, 'branches', 'manage');
    }

    /**
     * False when the employee is not in it (any more), e.g. moved meanwhile by someone else. Nobody can be removed from the main company.
     *
     * @param  array{transfer_date?: string|null, transfer_reason?: string|null}  $transfer  company only: the move back to the main one
     *
     * @throws GroupCompanyException
     */
    public function remove(string $field, int $groupId, int $userId, User $actor, array $transfer = []): bool
    {
        $next = $field === 'company' ? $this->companies->mainId() : null;
        if ($next === $groupId) {
            return false;
        }

        return DB::transaction(function () use ($field, $groupId, $userId, $actor, $next, $transfer) {
            $user = User::where('tenant_id', $actor->tenant_id)->where('role', '!=', 'admin')->lockForUpdate()->find($userId);
            $job = $user ? UserJobDetail::where('user_id', $user->id)->where(self::FIELDS[$field], $groupId)->first() : null;

            if ($user === null || $job === null) {
                return false;
            }
            if ($next !== null) {
                return $this->transfers->move($user, $next, $transfer['transfer_date'] ?? null, $transfer['transfer_reason'] ?? null, (int) $actor->id);
            }

            // Saved through the model: the audit log records old → new.
            return $job->setAttribute(self::FIELDS[$field], null)->save();
        });
    }
}
