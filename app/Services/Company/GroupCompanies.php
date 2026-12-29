<?php

namespace App\Services\Company;

use App\Models\Company;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Group Companies: several legal companies inside one tenant. The main company is the
 * tenant itself; the others have their own name, logo, address and registration numbers.
 * An employee without a (valid) company belongs to the main one.
 */
class GroupCompanies
{
    /** Registration numbers: the only fields of the main company that are edited here. */
    public const NUMBERS = ['tan_number', 'pf_number', 'esi_number', 'pt_number', 'lin_number'];

    /** company column => tenant column: what the main company takes from the tenant. */
    private const FROM_TENANT = [
        'name' => 'company_name', 'email' => 'email', 'phone' => 'phone', 'logo' => 'logo', 'address' => 'address', 'city' => 'city',
        'state' => 'state', 'country' => 'country', 'pincode' => 'pincode', 'gstnumber' => 'gst_number', 'pannumber' => 'pan_number',
    ];

    /** The tenant's own company; made when an old tenant has no row yet. */
    public function main(Tenant $tenant): Company
    {
        $main = Company::where('tenant_id', $tenant->id)->where('isdefault', 1)->orderBy('id')->first();
        if ($main) {
            return $main;
        }
        $main = new Company(['name' => $tenant->company_name, 'legal_name' => $tenant->company_name]);
        $main->forceFill(['tenant_id' => $tenant->id, 'isdefault' => 1, 'status' => 1])->save();

        return $main;
    }

    /** @return Collection<int, Company> main company first, then A–Z, each with `employees_count` (active people) */
    public function list(Tenant $tenant): Collection
    {
        $companies = $this->all($tenant);
        $counts = $this->activeCounts((int) $tenant->id);
        $others = (int) $companies->skip(1)->sum(fn (Company $company) => $counts[$company->id] ?? 0);

        return $companies->each(fn (Company $company) => $company->setAttribute('employees_count',
            $company->isdefault ? array_sum($counts) - $others : ($counts[$company->id] ?? 0)));
    }

    /** @return Collection<int, Company> main company first (with the tenant's own details), then A–Z; inactive ones too */
    public function all(Tenant $tenant): Collection
    {
        $main = $this->main($tenant);

        return Company::where('tenant_id', $tenant->id)->where('id', '!=', $main->id)->orderBy('name')->get()
            ->prepend($this->showTenantDetails($main, $tenant))->values();
    }

    /** @param array<string, mixed> $data validated input */
    public function create(Tenant $tenant, array $data, ?UploadedFile $logo, int $actorId): Company
    {
        $company = new Company($data);
        $company->forceFill(['tenant_id' => $tenant->id, 'isdefault' => 0, 'status' => 1, 'createdby' => $actorId]);
        $this->setLogo($company, $logo);
        $company->save();

        return $company;
    }

    /** @param array<string, mixed> $data validated input */
    public function update(Company $company, array $data, ?UploadedFile $logo): Company
    {
        if ($company->isdefault) {
            $data = array_intersect_key($data, array_flip(self::NUMBERS));
            $logo = null;
        }
        $company->fill($data);
        $this->setLogo($company, $logo);
        $company->save();

        return $company;
    }

    /** @throws GroupCompanyException */
    public function setStatus(Company $company, bool $active): Company
    {
        if (! $active && $company->isdefault) {
            throw new GroupCompanyException('The main company cannot be made inactive.');
        }
        $people = $active ? 0 : ($this->activeCounts((int) $company->tenant_id)[$company->id] ?? 0);
        if ($people > 0) {
            throw new GroupCompanyException("Move {$people} active employee(s) to another company first.");
        }
        $company->status = $active;
        $company->save();

        return $company;
    }

    /** @return array<string, string> state names for the form, as written in `tenants.state` ("Uttar Pradesh") */
    public static function states(): array
    {
        $names = DB::table('states')->where('status', 1)->orderBy('name')->pluck('name')
            ->map(fn ($name) => str_replace(' And ', ' and ', ucwords(strtolower(trim((string) $name)))))->all();

        return array_combine($names, $names);
    }

    /** On the object only, never saved: the tenant stays the one place where these are kept. */
    private function showTenantDetails(Company $main, Tenant $tenant): Company
    {
        foreach (self::FROM_TENANT as $column => $source) {
            $main->setAttribute($column, $tenant->getAttribute($source));
        }

        return $main->syncOriginal();
    }

    /** The old logo file is kept: payslips already made may still show it. */
    private function setLogo(Company $company, ?UploadedFile $logo): void
    {
        if ($logo) {
            $company->logo = file_storage()->upload($logo, 'tenant_logo')->path;
        }
    }

    /** @return array<int, int> company id (0 = none) => active employees */
    private function activeCounts(int $tenantId): array
    {
        return DB::table('users')->leftJoin('user_job_details as job', 'job.user_id', '=', 'users.id')
            ->where('users.tenant_id', $tenantId)->where('users.status', 1)->where('users.role', '!=', 'admin')
            ->selectRaw('COALESCE(job.company_id, 0) as company, COUNT(DISTINCT users.id) as people')
            ->groupBy('company')->pluck('people', 'company')->map(fn ($n) => (int) $n)->all();
    }
}
