<?php

namespace App\Services\Finance;

use App\Models\FinanceMember;
use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/** Finance → Salary Check. Steps and visibility: FinanceReviewService. */
class SalaryReviewService extends FinanceReviewService
{
    public function __construct(FinanceAccess $access, SalaryFinanceGate $gate)
    {
        parent::__construct($access, $gate);
    }

    protected function subjectType(): string
    {
        return FinanceReview::SALARY;
    }

    public function noun(): string
    {
        return 'salary';
    }

    public function problem(FinanceReview $review): ?string
    {
        $slip = MonthlyPayroll::whereKey($review->subject_id)->lockForUpdate()->first();
        if (! $slip || $slip->payment_status !== 'processed') {
            return 'payslip is no longer processed';
        }
        if (Money::toCents($slip->net_payable) !== Money::toCents($review->amount)) {
            return 'payslip amount has changed';
        }
        if (Money::toCents($slip->net_payable) < 0) {
            return 'net pay is negative';
        }

        return null;
    }

    public function lockSubjects(array $subjectIds): void
    {
        MonthlyPayroll::whereIn('id', $subjectIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    protected function limitAssignees(Builder $members): void
    {
        $members->where(fn ($q) => $q->where('level', FinanceMember::MANAGER)->orWhere('can_view_salary', true));
    }
}
