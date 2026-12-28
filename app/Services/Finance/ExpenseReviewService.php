<?php

namespace App\Services\Finance;

use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\FinanceReview;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/** Finance → Expense Check. Steps and visibility: FinanceReviewService. */
class ExpenseReviewService extends FinanceReviewService
{
    public function __construct(FinanceAccess $access, ExpenseFinanceGate $gate)
    {
        parent::__construct($access, $gate);
    }

    protected function subjectType(): string
    {
        return FinanceReview::EXPENSE;
    }

    public function noun(): string
    {
        return 'expense';
    }

    public function problem(FinanceReview $review): ?string
    {
        $expense = Expense::whereKey($review->subject_id)->lockForUpdate()->first();
        if (! $expense || $expense->status !== Expense::STATUS_APPROVED) {
            return 'is no longer approved';
        }

        return Money::toCents($expense->amount) !== Money::toCents($review->amount) ? 'amount has changed' : null;
    }

    public function lockSubjects(array $subjectIds): void
    {
        Expense::whereIn('id', $subjectIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    protected function holdProblem(FinanceReview $review): ?string
    {
        return Expense::whereKey($review->subject_id)->first()?->isRoutedThroughPayroll()
            ? 'was sent to payroll — release it from there first' : null;
    }

    /** Every finance member may see expenses. */
    protected function limitAssignees(Builder $members): void
    {
    }

    protected function orSearch(Builder $query, string $term): void
    {
        $query->orWhereIn('finance_reviews.subject_id', Expense::where(fn ($q) => $q->where('expense_number', 'like', "%{$term}%")
            ->orWhereIn('expense_group_id', ExpenseGroup::where('group_number', 'like', "%{$term}%")->select('id')))->select('id'));
    }

    /** What is still to pay; for paid ones, what was paid. */
    protected function amountSql(): string
    {
        return "finance_reviews.amount - IF(finance_reviews.status = 'settled', 0, COALESCE((SELECT e.paid_amount FROM expenses e WHERE e.id = finance_reviews.subject_id), 0))";
    }
}
