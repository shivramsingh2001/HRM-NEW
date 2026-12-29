<?php

namespace App\Services\Company;

use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FeatureService;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * HR users the admin limited to some group companies (`hr_company_access`). No row = every company.
 *
 * A limited HR user works with the people of their companies, with themselves and with the people
 * who report to them. Employee records get this from the LimitedToHrCompanies trait, lists of
 * people from User::mine() / EmployeeCompany::only(), approvals from AuthorizesByScope and
 * ApproverScope, employee ids in a request from the LimitHrCompanies middleware.
 * Nobody else (admin, manager, employee, jobs without a signed-in user) is touched.
 */
class CompanyAccess
{
    /** @var array<string, list<int>|null> "tenant:user" => company ids */
    private array $companies = [];

    /** @var array<string, bool> "user:employee" => may work with */
    private array $people = [];

    private ?int $mainId = null;

    public function __construct(private FeatureService $features, private GroupCompanies $groups)
    {
    }

    /**
     * The companies this user (default: the signed-in one) is limited to; null = no limit.
     *
     * @return list<int>|null
     */
    public function companyIds(?User $user = null): ?array
    {
        $user ??= $this->current();
        if (! $user || $user->role !== 'hr' || ! app()->bound('current_tenant')) {
            return null;
        }
        /** @var Tenant $tenant */
        $tenant = app('current_tenant');
        if ((int) $tenant->id !== (int) $user->tenant_id || ! $this->features->enabledForCurrentTenant('group_companies')) {
            return null;
        }
        $key = $tenant->id.':'.$user->id;
        if (! array_key_exists($key, $this->companies)) {
            $ids = array_values(DB::table('hr_company_access')->where('tenant_id', $tenant->id)->where('user_id', $user->id)
                ->pluck('company_id')->map(fn ($id) => (int) $id)->all());
            $this->companies[$key] = $ids ?: null;
        }

        return $this->companies[$key];
    }

    public function limited(): bool
    {
        return $this->companyIds() !== null;
    }

    /**
     * Limits a query to rows whose person ($userColumn) the signed-in user may work with.
     * $noJob = true when $userColumn is the person of left-joined job details: empty = main company.
     *
     * @template TQuery of QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function limit(QueryBuilder $query, string $userColumn, bool $noJob = false): QueryBuilder
    {
        $user = $this->current();
        $ids = $this->companyIds($user);
        if ($ids === null || ! $user) {
            return $query;
        }
        $main = in_array($this->mainId(), $ids, true);
        // Nothing stored, or a company that no longer exists, means the main company: with it, only the other companies are left out.
        $jobs = DB::table('user_job_details')->where('tenant_id', $user->tenant_id)->whereNotNull('user_id')->select('user_id')
            ->whereIn('company_id', $main ? $this->allIds()->diff($ids)->values() : $ids);
        $reportees = DB::table('user_reporting_heads')->where('reporting_head_id', $user->id)->select('user_id');

        return $query->where(fn (QueryBuilder $q) => $q->where($userColumn, $user->id)
            ->whereIn($userColumn, $jobs, 'or', $main)
            ->orWhereIn($userColumn, $reportees)
            ->when($noJob && $main, fn (QueryBuilder $q) => $q->orWhereNull($userColumn)));
    }

    /** May this user (default: the signed-in one) work with this employee, as far as companies go? */
    public function allows(int $employeeId, ?User $user = null): bool
    {
        $user ??= $this->current();
        $ids = $this->companyIds($user);
        if ($ids === null || ! $user || $employeeId === (int) $user->id) {
            return true;
        }
        $key = $user->id.':'.$employeeId;
        if (! isset($this->people[$key])) {
            $stored = (int) DB::table('user_job_details')->where('user_id', $employeeId)->value('company_id');
            $this->people[$key] = in_array($this->allIds()->contains($stored) ? $stored : $this->mainId(), $ids, true)
                || DB::table('user_reporting_heads')->where('reporting_head_id', $user->id)->where('user_id', $employeeId)->exists();
        }

        return $this->people[$key];
    }

    /** Stops the request (403) when the signed-in HR user may not work with this employee. */
    public function guard(int $employeeId): void
    {
        abort_unless($this->allows($employeeId), 403, 'This employee belongs to a company you do not have access to.');
    }

    /**
     * People to notify about an employee, without the HR users who are limited to other companies.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, User>
     */
    public function onlyConcerned(Collection $people, int $employeeId): Collection
    {
        return $people->filter(fn (User $user) => $this->allows($employeeId, $user))->values();
    }

    /** @return Collection<int, Collection<int, int>> HR user id => company ids, for the admin's popup */
    public function all(int $tenantId): Collection
    {
        return DB::table('hr_company_access')->where('tenant_id', $tenantId)->get(['user_id', 'company_id'])
            ->groupBy('user_id')->map(fn (Collection $rows) => $rows->pluck('company_id')->map(fn ($id) => (int) $id)->values());
    }

    /** @param list<int> $companyIds none = every company */
    public function save(User $hr, array $companyIds, User $actor): void
    {
        $now = now();
        $before = $this->all((int) $hr->tenant_id)->get($hr->id, collect())->sort()->values()->all();
        sort($companyIds);
        if ($before === $companyIds) {
            return;
        }
        DB::transaction(function () use ($hr, $companyIds, $now) {
            DB::table('hr_company_access')->where('tenant_id', $hr->tenant_id)->where('user_id', $hr->id)->delete();
            DB::table('hr_company_access')->insert(array_map(fn (int $id) => ['tenant_id' => $hr->tenant_id, 'user_id' => $hr->id,
                'company_id' => $id, 'created_at' => $now, 'updated_at' => $now], $companyIds));
        });
        $this->forget();
        app(AuditLogger::class)->record('tenant_user', (int) $actor->id, (int) $hr->tenant_id, 'user.company_access_changed', 'users', (int) $hr->id,
            ['companies' => $before], ['companies' => $companyIds]);
    }

    /** After a company, or who is in it, changed. */
    public function forget(): void
    {
        $this->companies = $this->people = [];
        $this->mainId = null;
    }

    /** Only a user who is already signed in: asking for one here would start the sign-in inside its own query. */
    private function current(): ?User
    {
        $user = Auth::hasUser() ? Auth::user() : null;

        return $user instanceof User ? $user : null;
    }

    private function mainId(): int
    {
        /** @var Tenant $tenant */
        $tenant = app('current_tenant');

        return $this->mainId ??= (int) $this->groups->main($tenant)->id;
    }

    /** @return Collection<int, int> */
    private function allIds(): Collection
    {
        return DB::table('companies')->where('tenant_id', app('current_tenant')->id)->pluck('id')->map(fn ($id) => (int) $id);
    }
}
