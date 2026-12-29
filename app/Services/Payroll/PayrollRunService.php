<?php

namespace App\Services\Payroll;

use App\Models\MonthlyPayroll;
use App\Models\PayrollComponent;
use App\Models\User;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\EmployeeCompany;
use App\Services\Payroll\Legacy\LegacyPayrollCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Process Payroll for a month — the batch behind monthly-payrolls.store:
 * period lock, which engine the company is on, who is eligible, the
 * already-processed / force-reprocess rules, the payroll run record and one
 * payslip per employee (a failing employee is reported, the rest continue).
 * Moved out of MonthlyPayrollController::store() unchanged (code-quality plan,
 * Phase 1); the controller validates and turns a PayrollRunException into the
 * same redirect + message as before.
 */
class PayrollRunService
{
    public function __construct(
        private LegacyPayrollCalculator $calculator,
        private PayslipWriter $payslips,
        private LoanDeductionService $loanDeductionService,
        private EmployeeCompany $companies,
        private CompanyTransfers $transfers,
    ) {}

    /** Legacy fixed-column engine: calculate + save one employee's payslip. */
    public function processLegacy(
        $employee,
        ?int $tenantId,
        string $yearMonth,
        string $startDate,
        string $endDate,
        bool $includeOvertime = true,
        bool $includeLoanDeductions = true
    ): MonthlyPayroll {
        $calc = $this->calculator->calculate($employee, $tenantId, $yearMonth, $startDate, $endDate, $includeOvertime, $includeLoanDeductions);

        return $this->payslips->createLegacy($calc, $employee, $yearMonth, $tenantId, $includeLoanDeductions);
    }

    /** Dynamic component engine (companies with payroll_dynamic_ui_enabled): calculate + save one payslip. */
    public function processDynamic($employee, ?int $tenantId, string $yearMonth, ?int $payrollRunId, bool $includeLoanDeductions = true): MonthlyPayroll
    {
        return $this->payslips->createDynamic($employee, $tenantId, $yearMonth, $payrollRunId, $includeLoanDeductions);
    }

    /** The company is on the dynamic component engine (Phase 8 cutover: all new runs use it). */
    public function usesDynamicEngine(?int $tenantId): bool
    {
        return $tenantId
            ? (bool) DB::table('tenants')->where('id', $tenantId)->value('payroll_dynamic_ui_enabled')
            : false;
    }

    /**
     * Who Process Payroll can pay: active employees with a salary on the
     * company's engine — a current dynamic salary structure (dynamic engine)
     * or a current legacy payroll assignment. Shared by run() and the
     * Process Payroll page's employee list, so the list never offers someone
     * the run would refuse.
     *
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    public function eligibleEmployeesQuery(?int $tenantId)
    {
        return $this->usesDynamicEngine($tenantId)
            ? User::mine()->where('status', 1)->whereHas('currentDynamicPayrollStructure')
            : User::mine()->where('status', 1)->whereHas('userPayrolls', fn ($q) => $q->where('is_current', true));
    }

    /**
     * Process $yearMonth for every eligible employee ('all') or the selected ones.
     *
     * With $companyId (Group Companies) only the people who were in that company at the end of the month.
     *
     * Employees whose payslip for the month is already processed / paid are
     * skipped (listed in 'skipped'), never replaced.
     *
     * @return array{processed: int, errors: string[], skipped: string[]}
     *
     * @throws PayrollRunException refused (locked month, nobody eligible, already processed …) or failed
     */
    public function run(
        ?int $tenantId,
        string $yearMonth,
        string $selection,
        array $selectedIds,
        bool $includeOvertime,
        bool $includeLoanDeductions,
        bool $forceReprocess,
        ?int $companyId = null
    ): array {
        try {
            DB::beginTransaction();

            $date = Carbon::createFromFormat('Y-m', $yearMonth);
            $startDate = $date->copy()->startOfMonth()->format('Y-m-d');
            $endDate = $date->copy()->endOfMonth()->format('Y-m-d');

            // Payroll rebuild — Phase 8 cutover: a tenant flagged onto the
            // dynamic engine is switched over completely for new runs (no
            // hybrid per-employee mix), so eligibility comes from having a
            // dynamic structure instead of a legacy UserPayroll assignment.
            // Existing legacy data/screens are never touched either way.

            if ($tenantId && app(\App\Services\Attendance\PeriodLockService::class)->isLocked($tenantId, $yearMonth)) {
                throw new PayrollRunException($yearMonth.' is locked. Reopen the period before processing payroll for it.');
            }

            $dynamicEngineEnabled = $this->usesDynamicEngine($tenantId);
            $employeeQuery = $this->eligibleEmployeesQuery($tenantId);
            if (! $dynamicEngineEnabled) {
                $employeeQuery->with([
                    'userPayrolls' => fn ($q) => $q->where('is_current', true)->latest(),
                    'userPayrolls.payrollMaster',
                ]);
            }

            if ($selection === 'selected') {
                $employeeQuery->whereIn('id', $selectedIds);
            }

            $employees = $employeeQuery->get();
            if ($companyId !== null && $this->companies->enabled()) {
                $employees = $this->transfers->inCompanyOn($employees, $companyId, $endDate); // someone transferred since is still paid by the old one
            }

            if ($employees->isEmpty()) {
                throw new PayrollRunException('No eligible employees found with active payroll assignments.');
            }

            // Company Policies → Overtime, automatic mode: bring this month's calculated overtime
            // up to date before it is paid (no-op in request mode).
            if ($tenantId) {
                app(\App\Services\Attendance\AutoOvertimeService::class)
                    ->syncMonth((int) $tenantId, $yearMonth, $employees->pluck('id')->all());
            }

            $processedCount = 0;
            $errors = [];
            $existingEmployees = [];
            $newEmployees = [];
            $skipped = [];

            $existingPayslips = MonthlyPayroll::whereIn('user_id', $employees->pluck('id'))
                ->where('payroll_month', $yearMonth)
                ->get()
                ->groupBy('user_id');

            foreach ($employees as $employee) {
                $payslips = $existingPayslips->get($employee->id);

                if (! $payslips) {
                    $newEmployees[] = $employee;
                } elseif ($payslips->contains(fn (MonthlyPayroll $mp) => ! auth()->user()->can('delete', $mp))) {
                    // Already processed / paid: never replaced here (same rule
                    // as destroy()). Skipped so everyone else is still paid;
                    // reopen the payslip to redo it.
                    $status = $payslips->first(fn (MonthlyPayroll $mp) => $mp->payment_status !== 'pending')->payment_status;
                    $skipped[] = $employee->name.' ('.$status.')';
                } else {
                    $existingEmployees[] = $employee;
                }
            }

            if (empty($newEmployees) && empty($existingEmployees)) {
                throw new PayrollRunException(
                    'Nothing to process: every selected employee already has a processed or paid payslip for '
                    .$date->format('F Y').' ('.implode(', ', $skipped).'). Reopen a payslip to process it again.'
                );
            }

            // A pending payslip is only replaced once the user confirms it.
            if (count($existingEmployees) > 0 && ! $forceReprocess) {
                $names = collect($existingEmployees)->pluck('name')->implode(', ');
                throw new PayrollRunException(
                    'These employees already have a pending payslip for '.$date->format('F Y').': '.$names
                    .'. Confirm below to replace them with a fresh calculation.',
                    'warning',
                    ['existing_employee_ids' => collect($existingEmployees)->pluck('id')->toArray()]
                );
            }

            if ($forceReprocess && count($existingEmployees) > 0) {
                $toReplace = $existingPayslips->only(collect($existingEmployees)->pluck('id')->all())->flatten();

                foreach ($toReplace as $mp) {
                    $this->loanDeductionService->revokeForPayroll($mp->id, $mp->tenant_id);
                    app(\App\Services\Expense\ExpenseReimbursementPayrollService::class)->revokeForPayroll($mp->id, $mp->tenant_id);
                    PayrollComponent::where('monthly_payroll_id', $mp->id)->delete();
                    $mp->delete();
                }
            }

            $allEmployees = array_merge($newEmployees, $existingEmployees);

            // Penalty from leave (Company Policies): this month's penalty half
            // days are paid from leave balance before the payslips are worked
            // out (already settled days are skipped, so a re-run takes nothing more).
            if ($tenantId) {
                app(\App\Services\Attendance\PenaltySettlementService::class)
                    ->settle((int) $tenantId, $yearMonth, collect($allEmployees)->pluck('id')->map(fn ($id) => (int) $id)->all(), false, Auth::id());
            }

            $payrollRunId = null;
            if ($dynamicEngineEnabled) {
                $period = \App\Models\PayrollPeriod::firstOrCreate(
                    ['tenant_id' => $tenantId, 'year_month' => $yearMonth],
                    ['status' => 'open']
                );
                $payrollRunId = \App\Models\PayrollRun::create([
                    'tenant_id' => $tenantId,
                    'payroll_period_id' => $period->id,
                    'run_number' => \App\Models\PayrollRun::where('payroll_period_id', $period->id)->count() + 1,
                    'status' => 'calculating',
                    'engine_version' => 'dynamic_v1',
                    'triggered_by' => Auth::id(),
                    'started_at' => now(),
                ])->id;
            }

            foreach ($allEmployees as $employee) {
                try {
                    $result = $dynamicEngineEnabled
                        ? $this->processDynamic(
                            $employee,
                            $tenantId,
                            $yearMonth,
                            $payrollRunId,
                            $includeLoanDeductions
                        )
                        : $this->processLegacy(
                            $employee,
                            $tenantId,
                            $yearMonth,
                            $startDate,
                            $endDate,
                            $includeOvertime,
                            $includeLoanDeductions
                        );

                    // Both engines return the saved payslip or throw (caught below).
                    // Days paid back this month (from leave / waived) are listed on the payslip.
                    $adjustedDays = $tenantId ? app(\App\Services\Attendance\DayAdjustmentService::class)->describeMonth((int) $employee->id, (int) $tenantId, $yearMonth) : [];
                    if ($adjustedDays) {
                        $result->update(['remarks' => trim($result->remarks . ' | Days paid back: ' . implode('; ', $adjustedDays), ' |')]);
                    }
                    $processedCount++;
                } catch (\Exception $e) {
                    $errors[] = "Employee {$employee->name} (ID: {$employee->employee_id}): ".$e->getMessage();
                    Log::error("Payroll processing error for employee {$employee->id}: ".$e->getMessage());
                }
            }

            if ($payrollRunId) {
                \App\Models\PayrollRun::whereKey($payrollRunId)->update([
                    'status' => 'calculated',
                    'completed_at' => now(),
                    'employees_included' => $processedCount,
                ]);
            }

            DB::commit();

            return ['processed' => $processedCount, 'errors' => $errors, 'skipped' => $skipped];
        } catch (PayrollRunException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Monthly payroll store error: '.$e->getMessage());

            throw new PayrollRunException('Failed to process payroll: '.$e->getMessage());
        }
    }
}
