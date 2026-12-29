<?php

namespace App\Services\Payroll;

use App\Models\MonthlyPayroll;
use App\Models\PayrollAuditLog;
use App\Models\User;
use App\Services\Attendance\PeriodLockService;
use App\Services\Expense\ExpenseReimbursementPayrollService;
use App\Services\Finance\SalaryFinanceGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The one place a payslip's payment_status changes (single, bulk, reopen) —
 * Finance module plan, Phase 1.
 *
 *  - A paid payslip only leaves "paid" through reopen(), with a reason, and is
 *    never paid twice (rows are locked and re-checked inside the transaction).
 *  - "Paid" needs a date and a mode, plus a reference unless it is cash.
 *  - Every change is saved through the model, so LogsPayrollActivity writes a
 *    payroll_audit_logs row for each payslip, bulk included.
 *  - When the payslip goes through Finance (SalaryFinanceGate), HR cannot mark
 *    it paid here: only payByFinance() / reverseByFinance(), called by
 *    App\Services\Finance\SalarySettlementService, may do that.
 */
class SalaryPaymentService
{
    public const MODES = ['Bank Transfer', 'UPI', 'Cheque', 'Online', 'Cash'];

    /** Modes with no bank / transaction reference to record. */
    public const MODES_WITHOUT_REFERENCE = ['Cash'];

    private const CLEARED = ['payment_date' => null, 'payment_mode' => null, 'transaction_reference' => null];

    public function __construct(
        private ExpenseReimbursementPayrollService $reimbursements,
        private PeriodLockService $periodLock,
        private SalaryFinanceGate $finance,
    ) {
    }

    /** Why this payslip cannot move to $newStatus, or null when it can. */
    public function refusal(MonthlyPayroll $slip, string $newStatus): ?string
    {
        if ($slip->payment_status === 'paid') {
            return $newStatus === 'paid'
                ? 'already paid'
                : 'already paid — use "Reopen for Correction" with a reason to change it';
        }
        if ($slip->payment_status === 'cancelled' && $newStatus === 'paid') {
            return 'cancelled — reopen it before paying';
        }
        if ($newStatus === 'paid' && $this->finance->applies($slip)) {
            return 'paid by Finance — mark it as Processed and Finance will check and pay it';
        }

        return null;
    }

    /**
     * Move the payslips to $newStatus. Ones that may not move are skipped and
     * reported; if a linked reimbursement cannot be paid, nothing is changed.
     *
     * @param  array<int, int|string>  $ids
     * @param  array{payment_date?: ?string, payment_mode?: ?string, transaction_reference?: ?string}  $payment  used for "paid" only
     * @return array{changed: array<int, array{slip: MonthlyPayroll, from: string}>, skipped: array<int, array{name: string, reason: string}>}
     *
     * @throws \App\Exceptions\ExpenseException
     */
    public function changeStatus(array $ids, string $newStatus, array $payment, ?string $remark, ?User $actor): array
    {
        $result = DB::transaction(function () use ($ids, $newStatus, $payment, $remark, $actor) {
            $changed = $skipped = [];

            $slips = MonthlyPayroll::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $names = User::whereIn('id', $slips->pluck('user_id'))->pluck('name', 'id');

            foreach ($slips as $slip) {
                if ($reason = $this->refusal($slip, $newStatus)) {
                    $skipped[] = ['name' => $names[$slip->user_id] ?? 'Payslip #'.$slip->id, 'reason' => $reason];

                    continue;
                }

                $from = $slip->payment_status;
                $data = ['payment_status' => $newStatus];
                if ($remark) {
                    $data['remarks'] = trim($slip->remarks.' | '.$remark, ' |');
                }
                if ($newStatus === 'paid') {
                    $data['payment_date'] = $payment['payment_date'] ?? now()->toDateString();
                    $data['payment_mode'] = $payment['payment_mode'] ?? null;
                    $data['transaction_reference'] = $payment['transaction_reference'] ?? null;
                }

                $slip->update($data);
                $this->reimbursements->onPayrollStatusChange($slip, $from, $newStatus, $actor);
                $newStatus === 'processed'
                    ? $this->finance->onProcessed($slip, $actor)
                    : $this->finance->onReturned($slip, $actor, 'Payslip set to '.$newStatus);
                $changed[] = ['slip' => $slip, 'from' => $from];
            }

            return ['changed' => $changed, 'skipped' => $skipped];
        });

        collect($result['changed'])
            ->unique(fn ($row) => $row['slip']->tenant_id.'|'.$row['slip']->payroll_month)
            ->each(fn ($row) => $this->lockPeriod($row['slip'], $newStatus, $actor));

        return $result;
    }

    /**
     * Put a processed / paid / cancelled payslip back to pending so it can be
     * corrected. The old payment details move into the audit log and are
     * cleared from the payslip, so a corrected payslip never carries the
     * reference of the reversed payment.
     *
     * @return string the previous status
     *
     * @throws SalaryPaymentException|\App\Exceptions\ExpenseException
     */
    public function reopen(MonthlyPayroll $slip, string $reason, ?User $actor): string
    {
        return DB::transaction(function () use ($slip, $reason, $actor) {
            $locked = MonthlyPayroll::whereKey($slip->id)->lockForUpdate()->firstOrFail();
            $from = $locked->payment_status;
            if ($from === 'pending') {
                throw new SalaryPaymentException('This payroll is already pending -- nothing to reopen.');
            }
            if ($from === 'paid' && ($why = $this->finance->reopenRefusal($locked, $reason, $actor))) {
                throw new SalaryPaymentException($why);
            }

            $old = $this->paymentDetails($locked);
            $locked->update(self::CLEARED + ['payment_status' => 'pending']);
            // A paid payslip's reimbursement payments are reversed so the payslip can be corrected and paid again.
            $this->reimbursements->onPayrollStatusChange($locked, $from, 'pending', $actor);
            $this->finance->onReturned($locked, $actor, $reason);
            $this->audit($locked, 'reopened', $old, ['payment_status' => 'pending', 'reason' => $reason], $actor);

            return $from;
        });
    }

    /**
     * Finance pays a payslip it has verified (inside the settlement's transaction).
     *
     * @param  array{payment_date: string, payment_mode: string, transaction_reference: ?string}  $payment
     *
     * @throws SalaryPaymentException|\App\Exceptions\ExpenseException
     */
    public function payByFinance(MonthlyPayroll $slip, array $payment, string $voucher, ?User $actor): void
    {
        $locked = MonthlyPayroll::whereKey($slip->id)->lockForUpdate()->firstOrFail();
        if ($locked->payment_status !== 'processed') {
            throw new SalaryPaymentException('the '.$locked->payroll_month.' payslip is '.$locked->payment_status.', not processed.');
        }
        $locked->update($payment + ['payment_status' => 'paid', 'remarks' => trim($locked->remarks.' | Paid by Finance '.$voucher, ' |')]);
        $this->reimbursements->onPayrollStatusChange($locked, 'processed', 'paid', $actor);
        DB::afterCommit(fn () => $this->lockPeriod($locked, 'paid', $actor));
    }

    /**
     * Finance takes a payment back: the payslip is processed again and its
     * payment details move into the audit log.
     *
     * @throws SalaryPaymentException|\App\Exceptions\ExpenseException
     */
    public function reverseByFinance(MonthlyPayroll $slip, string $voucher, string $reason, ?User $actor): void
    {
        $locked = MonthlyPayroll::whereKey($slip->id)->lockForUpdate()->firstOrFail();
        if ($locked->payment_status !== 'paid') {
            throw new SalaryPaymentException('the '.$locked->payroll_month.' payslip is '.$locked->payment_status.', not paid.');
        }
        $old = $this->paymentDetails($locked);
        $locked->update(self::CLEARED + ['payment_status' => 'processed']);
        $this->reimbursements->onPayrollStatusChange($locked, 'paid', 'processed', $actor);
        // The action column is a fixed list; the voucher number tells this apart from an HR reopen.
        $this->audit($locked, 'reopened', $old, ['payment_status' => 'processed', 'finance_voucher_reversed' => $voucher, 'reason' => $reason], $actor);
    }

    /** @return array<string, ?string> */
    private function paymentDetails(MonthlyPayroll $slip): array
    {
        return [
            'payment_status' => $slip->payment_status,
            'payment_date' => $slip->payment_date?->toDateString(),
            'payment_mode' => $slip->payment_mode,
            'transaction_reference' => $slip->transaction_reference,
        ];
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function audit(MonthlyPayroll $slip, string $action, array $old, array $new, ?User $actor): void
    {
        PayrollAuditLog::create([
            'tenant_id' => $slip->tenant_id,
            'auditable_type' => MonthlyPayroll::class,
            'auditable_id' => $slip->id,
            'action' => $action,
            'actor_id' => $actor?->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    /**
     * Tier 2 / T2-E — freeze a tenant's attendance for a month once its payroll
     * is processed or paid, so later edits require an explicit override.
     */
    private function lockPeriod(MonthlyPayroll $slip, string $status, ?User $actor): void
    {
        if (! config('attendance.period_autolock') || ! $slip->tenant_id || ! $slip->payroll_month
            || ! in_array($status, ['processed', 'paid'], true)) {
            return;
        }

        try {
            $this->periodLock->lock((int) $slip->tenant_id, $slip->payroll_month, $actor?->id, 'Payroll '.$status);
            event(new \App\Events\AttendanceDomainEvent('attendance.month_finalised', (int) $slip->tenant_id, [
                'year_month' => $slip->payroll_month,
                'reason' => 'payroll '.$status,
            ]));
        } catch (\Throwable $e) {
            Log::warning('Payroll period lock failed: '.$e->getMessage());
        }
    }
}
