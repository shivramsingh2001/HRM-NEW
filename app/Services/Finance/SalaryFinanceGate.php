<?php

namespace App\Services\Finance;

use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Models\SalarySettlementItem;
use App\Models\User;

/**
 * The link between a payslip and Finance: does this payslip go through Finance,
 * and keep its review in step when HR processes, reopens or cancels it. Called
 * by SalaryPaymentService inside its transaction.
 */
class SalaryFinanceGate extends FinanceGate
{
    protected function subjectType(): string
    {
        return FinanceReview::SALARY;
    }

    public function applies(MonthlyPayroll $slip): bool
    {
        $start = $this->startMonth((int) $slip->tenant_id);

        return $start !== null && $slip->payroll_month >= $start;
    }

    /**
     * Finance status of payslips for HR's payroll pages (empty when Finance does not apply to any).
     *
     * @param  iterable<MonthlyPayroll>  $slips
     * @return \Illuminate\Support\Collection<int, FinanceReview> payslip id => review
     */
    public function reviewsFor(iterable $slips): \Illuminate\Support\Collection
    {
        $ids = collect($slips)->filter(fn (MonthlyPayroll $slip) => $this->applies($slip))->pluck('id');

        return $ids->isEmpty() ? collect() : FinanceReview::where('subject_type', FinanceReview::SALARY)
            ->whereIn('subject_id', $ids)->where('status', '!=', FinanceReview::RETURNED)->get()->keyBy('subject_id');
    }

    public function onProcessed(MonthlyPayroll $slip, ?User $actor): void
    {
        if ($this->applies($slip)) {
            $this->open($slip, $actor);
        }
    }

    /** HR took the payslip back (reopened, set to pending, cancelled): it leaves the finance queue. */
    public function onReturned(MonthlyPayroll $slip, ?User $actor, ?string $note): void
    {
        $this->returnReview((int) $slip->id, $actor, $note);
    }

    /**
     * May a paid payslip be reopened by HR? A payment made by Finance has to be
     * reversed there. If the module was switched off since, nobody could do
     * that, so the reopen itself records the reversal.
     *
     * @return string|null why not
     */
    public function reopenRefusal(MonthlyPayroll $slip, string $reason, ?User $actor): ?string
    {
        $item = SalarySettlementItem::where('active_payroll_id', $slip->id)->lockForUpdate()->first();
        if (! $item) {
            return null;
        }
        if ($this->access->enabled((int) $slip->tenant_id)) {
            return 'This salary was paid by Finance (voucher '.($item->settlement->voucher_number ?? '—').'). Ask Finance to reverse the payment first.';
        }
        $item->update(['active_payroll_id' => null, 'reversed_by' => $actor?->id, 'reversed_at' => now(), 'reversal_reason' => $reason]);

        return null;
    }

    /** Bring processed payslips that Finance has not seen yet into the queue (e.g. processed before the module was switched on). */
    public function sync(int $tenantId): void
    {
        $start = $this->startMonth($tenantId);
        if ($start === null) {
            return;
        }

        MonthlyPayroll::where('tenant_id', $tenantId)->where('payment_status', 'processed')->where('payroll_month', '>=', $start)
            ->whereNotIn('id', FinanceReview::where('tenant_id', $tenantId)->where('subject_type', FinanceReview::SALARY)
                ->whereIn('status', FinanceReview::OPEN)->select('subject_id'))
            ->get()->each(fn (MonthlyPayroll $slip) => $this->open($slip, null));
    }

    private function open(MonthlyPayroll $slip, ?User $actor): void
    {
        $this->openReview((int) $slip->tenant_id, (int) $slip->id,
            ['user_id' => (int) $slip->user_id, 'period' => $slip->payroll_month, 'amount' => $slip->net_payable], $actor);
    }
}
