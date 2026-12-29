<?php

namespace App\Services\Payroll;

use App\Models\MonthlyPayroll;
use App\Models\Tenant;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\EmployeeCompany;
use App\Services\Company\GroupCompanies;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * The group company of a payslip. It is stored on the payslip with the company's details
 * as they were that day, so a transfer or a changed address never alters an old payslip.
 * Nothing stored (feature off, or made before it) = the main company, printed from `tenants`.
 */
class PayslipCompany
{
    private const DETAILS = [
        'name', 'legal_name', 'email', 'phone', 'logo', 'address', 'city', 'state', 'country', 'pincode',
        'gstnumber', 'pannumber', ...GroupCompanies::NUMBERS,
    ];

    public function __construct(private EmployeeCompany $companies, private CompanyTransfers $transfers) {}

    /** @return array{company_id?: int, company_details?: array<string, mixed>} columns for a new payslip; empty when the feature is off */
    public function columnsFor(int $userId, ?int $tenantId, ?string $yearMonth = null): array
    {
        if (! $this->enabledFor($tenantId)) {
            return [];
        }
        $company = $this->companies->find($this->storedCompany($userId, $yearMonth));

        return [
            'company_id' => (int) $company->id,
            'company_details' => ['main' => (bool) $company->isdefault] + $company->only(self::DETAILS),
        ];
    }

    /**
     * The state whose Professional Tax applies. A payslip that exists for the month decides
     * (its PDF is calculated again on every download), else the employee's company at the end of the month.
     */
    public function stateFor(int $userId, int $tenantId, ?string $yearMonth = null): ?string
    {
        $slip = $yearMonth === null ? null : MonthlyPayroll::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->where('payroll_month', $yearMonth)->latest('id')->first(['id', 'company_details']);
        if ($slip) {
            $state = data_get($slip->company_details, 'state');
        } else {
            $state = $this->enabledFor($tenantId) ? $this->companies->find($this->storedCompany($userId, $yearMonth))->getAttribute('state') : null;
        }

        return $state ?: Tenant::withoutGlobalScopes()->whereKey($tenantId)->value('state');
    }

    /**
     * Payslips of one company; the main one also has those without a stored company.
     *
     * @param  Builder<MonthlyPayroll>  $payslips
     * @return Builder<MonthlyPayroll>
     */
    public function limit(Builder $payslips, ?int $companyId): Builder
    {
        return $this->companies->onlyStored($payslips, $payslips->qualifyColumn('company_id'), $this->companies->picked($companyId));
    }

    /** The company's name as stored on the payslip. */
    public function nameOf(MonthlyPayroll $payslip): string
    {
        return (string) (data_get($payslip->company_details, 'name') ?: $this->companies->nameOf($payslip->company_id));
    }

    /** The payroll may run for another tenant than the one of this request (console). */
    private function enabledFor(?int $tenantId): bool
    {
        return $this->companies->enabled() && (int) app('current_tenant')->id === $tenantId;
    }

    /** The company on the last day of the payroll month; without a month, or before it has ended, today's. */
    private function storedCompany(int $userId, ?string $yearMonth = null): ?int
    {
        return $this->transfers->companyOn($userId, $yearMonth ? Carbon::parse($yearMonth.'-01')->endOfMonth()->toDateString() : today()->toDateString());
    }
}
