<?php

namespace App\Services\Company;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\FeatureService;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which group company an employee belongs to (`user_job_details.company_id`). Empty or
 * unknown = the main company; always ask here instead of reading the column, so every
 * list, count and form agrees. Works on the current tenant.
 */
class EmployeeCompany
{
    /** @var Collection<int, Company>|null */
    private ?Collection $all = null;

    public function __construct(private GroupCompanies $companies, private FeatureService $features, private CompanyAccess $access)
    {
    }

    public function enabled(): bool
    {
        // Without a tenant (system jobs) FeatureService says yes to everything.
        return app()->bound('current_tenant') && $this->features->enabledForCurrentTenant('group_companies');
    }

    /** @return Collection<int, string> id => name of the active companies this user works with, main first; empty when the feature is off */
    public function choices(): Collection
    {
        return $this->enabled() ? $this->mine($this->all()->filter(fn (Company $company) => $company->status)->map(fn (Company $company) => $company->name)) : collect();
    }

    /**
     * Without the companies an HR user has no access to.
     *
     * @param  Collection<int, string>  $names
     * @return Collection<int, string>
     */
    public function mine(Collection $names): Collection
    {
        $ids = $this->access->companyIds();

        return $ids === null ? $names : $names->only($ids);
    }

    /** A new employee starts in the first company this user works with; nothing is stored when that is the main one. */
    public function startOf(User $employee): void
    {
        $first = $this->choices()->keys()->first();
        if ($first !== null && $first !== $this->mainId()) {
            UserJobDetail::firstOrNew(['user_id' => $employee->id], ['tenant_id' => $employee->tenant_id])->setAttribute('company_id', $first)->save();
        }
    }

    /** @return Collection<string, string> state => names of its active companies ("A, B"); empty when the feature is off */
    public function activeStates(): Collection
    {
        return $this->enabled() ? $this->all()->filter(fn (Company $company) => $company->status && $company->getAttribute('state'))
            ->groupBy(fn (Company $company) => (string) $company->getAttribute('state'))
            ->map(fn (Collection $companies) => $companies->pluck('name')->implode(', ')) : collect();
    }

    /** @return Collection<int, string> id => name of every company, inactive ones too, main first */
    public function names(): Collection
    {
        return $this->all()->map(fn (Company $company) => $company->name);
    }

    /** @return Collection<int, string> names() for a filter dropdown; empty when the feature is off or there is only one company */
    public function filterNames(): Collection
    {
        $names = $this->enabled() ? $this->mine($this->names()) : collect();

        return $names->count() > 1 ? $names : collect();
    }

    public function mainId(): int
    {
        return (int) $this->all()->keys()->first();
    }

    /** The company a stored `company_id` really means. */
    public function idOf(mixed $stored): int
    {
        return $this->all()->has((int) $stored) ? (int) $stored : $this->mainId();
    }

    public function nameOf(mixed $stored): string
    {
        return (string) $this->find($stored)->name;
    }

    /** The main company comes with the tenant's own name, address, logo and state. */
    public function find(mixed $stored): Company
    {
        return $this->all()->get($this->idOf($stored)) ?? throw new \LogicException('A tenant always has a main company.');
    }

    /**
     * Limits a query on users to the people of one company, or to everyone else.
     *
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    public function limit(Builder $users, int $companyId, bool $inside = true): Builder
    {
        return $this->only($users, 'users.id', $companyId, $inside);
    }

    /** The company chosen in a page's Company filter (?company=); null = all companies, or the feature is off. */
    public function picked(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 && $this->enabled() ? (int) $value : null;
    }

    /**
     * only() with the raw value of a page's Company filter.
     *
     * @template TQuery of QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function onlyPicked(QueryBuilder $query, string $userColumn, mixed $value): QueryBuilder
    {
        return $this->only($query, $userColumn, $this->picked($value));
    }

    /**
     * Limits any query to rows whose person ($userColumn) is in one company; null = every
     * company this user works with (CompanyAccess). An unknown company has nobody.
     *
     * @template TQuery of QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function only(QueryBuilder $query, string $userColumn, ?int $companyId, bool $inside = true): QueryBuilder
    {
        $query = $this->access->limit($query, $userColumn);
        if ($companyId === null) {
            return $query;
        }
        if (! $this->all()->has($companyId)) {
            return $inside ? $query->whereRaw('1 = 0') : $query;
        }
        $main = $companyId === $this->mainId();
        $ids = $main ? $this->all()->keys()->reject(fn (int $id) => $id === $companyId)->all() : [$companyId];

        // Main = everyone who is not in one of the others, so also people without job details.
        return $query->whereIn($userColumn, UserJobDetail::query()->whereIn('company_id', $ids)->select('user_id'), 'and', $main === $inside);
    }

    /**
     * The same for a query that has the stored company itself (joined job details, payslips):
     * nothing stored = the main company.
     *
     * @template TQuery of QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function onlyStored(QueryBuilder $query, string $companyColumn, ?int $companyId): QueryBuilder
    {
        if ($companyId === null) {
            return $query;
        }
        if ($companyId !== $this->mainId()) {
            return $query->where($companyColumn, $companyId);
        }
        $others = $this->all()->keys()->reject(fn (int $id) => $id === $companyId)->all();

        return $query->where(fn (QueryBuilder $q) => $q->whereNull($companyColumn)->orWhereNotIn($companyColumn, $others));
    }

    /** @return Collection<int, Company> by id, main first (with the tenant's name), then A–Z; inactive ones too */
    private function all(): Collection
    {
        if ($this->all === null) {
            /** @var Tenant $tenant */
            $tenant = app('current_tenant');
            $this->all = $this->companies->all($tenant)->keyBy('id');
        }

        return $this->all;
    }
}
