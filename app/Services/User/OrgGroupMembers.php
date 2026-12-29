<?php

namespace App\Services\User;

use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\FeatureService;
use App\Services\RbacService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Department, designation and branch detail pages: who is in it, who can be added, and
 * removing one person. Adding is the ordinary bulk update (EmployeeBulkUpdater).
 * An employee has one of each, so adding moves them.
 */
class OrgGroupMembers
{
    /** field => its column in user_job_details */
    public const FIELDS = ['department' => 'department', 'designation' => 'designation', 'branch' => 'branch_id'];

    public function __construct(private EmployeeBulkValues $values)
    {
    }

    /** @return Collection<int, User> active people in it, A–Z, each with `head_names` (reporting heads, main one first) */
    public function members(string $field, int $groupId): Collection
    {
        $users = $this->withJobs(User::where('status', 1)
            ->whereIn('id', UserJobDetail::where(self::FIELDS[$field], $groupId)->select('user_id'))
            ->orderBy('name')->get());
        $ids = array_values($users->map(fn (User $user) => (int) $user->id)->all());
        $heads = array_column($ids ? $this->values->for('reporting_head', $ids, (int) $users->first()?->tenant_id) : [], 'current', 'user_id');

        return $users->each(fn (User $user) => $user->setAttribute('head_names', $heads[$user->id] ?? 'Not set'));
    }

    /** @return Collection<int, User> active employees who are not in it, with what they have now */
    public function candidates(string $field, int $groupId): Collection
    {
        return $this->withJobs(User::where('status', 1)->where('role', '!=', 'admin')
            ->whereNotIn('id', UserJobDetail::where(self::FIELDS[$field], $groupId)->whereNotNull('user_id')->select('user_id'))
            ->orderBy('name')->get());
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

    /** False when the employee is not in it (any more), e.g. moved meanwhile by someone else. */
    public function remove(string $field, int $groupId, int $userId, User $actor): bool
    {
        return DB::transaction(function () use ($field, $groupId, $userId, $actor) {
            $user = User::where('tenant_id', $actor->tenant_id)->where('role', '!=', 'admin')->lockForUpdate()->find($userId);
            $job = $user ? UserJobDetail::where('user_id', $user->id)->where(self::FIELDS[$field], $groupId)->first() : null;

            // Saved through the model: the audit log records old → new.
            return $job !== null && $job->setAttribute(self::FIELDS[$field], null)->save();
        });
    }
}
