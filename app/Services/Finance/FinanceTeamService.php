<?php

namespace App\Services\Finance;

use App\Models\FinanceMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `finance_members`. Admin manages the whole finance team;
 * a Finance Manager manages Finance Employees only, so nobody but an admin can
 * create, change or switch off a Finance Manager.
 */
class FinanceTeamService
{
    /** @return Collection<int, FinanceMember> */
    public function members(int $tenantId): Collection
    {
        return FinanceMember::where('tenant_id', $tenantId)
            ->with(['user:id,name,employee_id,email,role,status', 'financeManager:id,name'])
            ->orderByRaw("status = 'active' DESC, level = 'manager' DESC, id")
            ->get();
    }

    /** Active employees / managers who are not in the finance team yet. @return Collection<int, User> */
    public function candidates(int $tenantId): Collection
    {
        return User::where('tenant_id', $tenantId)->where('status', '1')
            ->whereIn('role', FinanceAccess::ELIGIBLE_ROLES)
            ->whereNotIn('id', FinanceMember::where('tenant_id', $tenantId)->select('user_id'))
            ->orderBy('name')->get(['id', 'name', 'employee_id']);
    }

    /** @return Collection<int, User> people a Finance Employee can report to */
    public function financeManagers(int $tenantId): Collection
    {
        return User::where('tenant_id', $tenantId)->where('status', '1')
            ->whereIn('role', FinanceAccess::ELIGIBLE_ROLES)
            ->whereIn('id', FinanceMember::where('tenant_id', $tenantId)->where('status', 'active')
                ->where('level', FinanceMember::MANAGER)->select('user_id'))
            ->orderBy('name')->get(['id', 'name', 'employee_id']);
    }

    public function mayManage(User $actor, string $level): bool
    {
        return $actor->role === 'admin' || $level === FinanceMember::EMPLOYEE;
    }

    /** @param array<string, mixed> $data validated input */
    public function add(int $tenantId, array $data, User $actor): FinanceMember
    {
        $this->authorize($actor, $data['level']);
        $userId = (int) $data['user_id'];
        if (! $this->candidates($tenantId)->contains('id', $userId)) {
            throw new FinanceException('Choose an active employee or manager who is not in the finance team yet.');
        }

        return FinanceMember::create($this->columns($tenantId, $data, $userId) + [
            'tenant_id' => $tenantId, 'user_id' => $userId, 'status' => 'active',
            'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
    }

    /** @param array<string, mixed> $data validated input */
    public function update(FinanceMember $member, array $data, User $actor): FinanceMember
    {
        $this->authorize($actor, $member->level);
        $this->authorize($actor, $data['level']);

        return DB::transaction(function () use ($member, $data, $actor) {
            $member->update($this->columns((int) $member->tenant_id, $data, (int) $member->user_id) + ['updated_by' => $actor->id]);
            $this->releaseTeamIfNoLongerManager($member, $actor);

            return $member;
        });
    }

    public function setStatus(FinanceMember $member, string $status, User $actor): FinanceMember
    {
        $this->authorize($actor, $member->level);

        return DB::transaction(function () use ($member, $status, $actor) {
            $member->update(['status' => $status, 'updated_by' => $actor->id]);
            $this->releaseTeamIfNoLongerManager($member, $actor);

            return $member;
        });
    }

    private function authorize(User $actor, string $level): void
    {
        if (! $this->mayManage($actor, $level)) {
            throw new FinanceException('Only an admin can add or change a Finance Manager.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(int $tenantId, array $data, int $userId): array
    {
        if ($data['level'] === FinanceMember::MANAGER) {
            return ['level' => FinanceMember::MANAGER, 'finance_manager_id' => null,
                'can_view_salary' => true, 'can_settle' => true, 'can_export' => true];
        }

        $managerId = isset($data['finance_manager_id']) ? (int) $data['finance_manager_id'] : null;
        if ($managerId && ($managerId === $userId || ! $this->financeManagers($tenantId)->contains('id', $managerId))) {
            throw new FinanceException('Choose an active Finance Manager to report to.');
        }

        return ['level' => FinanceMember::EMPLOYEE, 'finance_manager_id' => $managerId,
            'can_view_salary' => (bool) ($data['can_view_salary'] ?? false),
            'can_settle' => (bool) ($data['can_settle'] ?? false),
            'can_export' => (bool) ($data['can_export'] ?? false)];
    }

    /** People who reported to them now report to every Finance Manager. */
    private function releaseTeamIfNoLongerManager(FinanceMember $member, User $actor): void
    {
        if ($member->level === FinanceMember::MANAGER && $member->status === 'active') {
            return;
        }
        FinanceMember::where('tenant_id', $member->tenant_id)->where('finance_manager_id', $member->user_id)->get()
            ->each(fn (FinanceMember $m) => $m->update(['finance_manager_id' => null, 'updated_by' => $actor->id]));
    }
}
