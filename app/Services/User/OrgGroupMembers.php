<?php

namespace App\Services\User;

use App\Models\User;
use App\Models\UserJobDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Department and designation detail pages: who is in it, who can be added, and
 * removing one person. Adding is the ordinary bulk update (EmployeeBulkUpdater).
 * An employee has one department and one designation, so adding moves them.
 */
class OrgGroupMembers
{
    /** Columns of user_job_details this works on */
    public const FIELDS = ['department', 'designation'];

    /** @return Collection<int, User> active people in it, A–Z */
    public function members(string $field, int $groupId): Collection
    {
        return $this->withJobs(User::where('status', 1)
            ->whereIn('id', UserJobDetail::where($field, $groupId)->select('user_id'))
            ->orderBy('name')->get());
    }

    /** @return Collection<int, User> active employees who are not in it, with what they have now */
    public function candidates(string $field, int $groupId): Collection
    {
        return $this->withJobs(User::where('status', 1)->where('role', '!=', 'admin')
            ->whereNotIn('id', UserJobDetail::where($field, $groupId)->whereNotNull('user_id')->select('user_id'))
            ->orderBy('name')->get());
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function withJobs(Collection $users): Collection
    {
        $jobs = UserJobDetail::with(['Designation', 'Department'])->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');

        return $users->each(fn (User $user) => $user->setRelation('jobDetails', $jobs->get($user->id)));
    }

    /** False when the employee is not in it (any more), e.g. moved meanwhile by someone else. */
    public function remove(string $field, int $groupId, int $userId, User $actor): bool
    {
        return DB::transaction(function () use ($field, $groupId, $userId, $actor) {
            $user = User::where('tenant_id', $actor->tenant_id)->where('role', '!=', 'admin')->lockForUpdate()->find($userId);
            $job = $user ? UserJobDetail::where('user_id', $user->id)->where($field, $groupId)->first() : null;

            // Saved through the model: the audit log records old → new.
            return $job !== null && $job->setAttribute($field, null)->save();
        });
    }
}
