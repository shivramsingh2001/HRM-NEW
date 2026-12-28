<?php

namespace App\Services\Finance;

use App\Models\Expense;
use App\Models\FinanceReview;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The link between an expense and Finance. Advances and reimbursements approved
 * in or after the start month have to be verified by Finance before any money
 * goes out; settlements move no money and stay out.
 *
 * The rules are asked by ExpensePaymentService and
 * ExpenseReimbursementPayrollService, the only writers of expense payments, so
 * every page, bulk action and API call obeys them. The callers hold the lock on
 * the expense row (order: expense, then review).
 */
class ExpenseFinanceGate extends FinanceGate
{
    private const TYPES = [Expense::TYPE_ADVANCE, Expense::TYPE_REIMBURSEMENT];

    protected function subjectType(): string
    {
        return FinanceReview::EXPENSE;
    }

    public function applies(Expense $expense): bool
    {
        if (! $expense->approved_at || ! in_array($expense->requirement_type, self::TYPES, true)) {
            return false;
        }
        $start = $this->startMonth((int) $expense->tenant_id);

        return $start !== null && $expense->approved_at->format('Y-m') >= $start;
    }

    // ----------------------------------------------------------------- rules

    /**
     * @param  iterable<Expense>  $expenses
     * @return Collection<int, FinanceReview> expense id => review, for those that go through Finance
     */
    public function reviewsFor(iterable $expenses): Collection
    {
        $ids = collect($expenses)->filter(fn (Expense $e) => $this->applies($e))->pluck('id');

        return $ids->isEmpty() ? collect() : FinanceReview::where('subject_type', FinanceReview::EXPENSE)
            ->whereIn('subject_id', $ids)->get()->keyBy('subject_id');
    }

    /**
     * Load the finance status shown on Team Expenses, for the rows and the lines of their claims.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, Expense>  $expenses
     */
    public function loadStatus(\Illuminate\Database\Eloquent\Collection $expenses, int $tenantId): void
    {
        if ($this->startMonth($tenantId) !== null) {
            $expenses->loadMissing(['financeReview', 'group.expenses.financeReview']);
        }
    }

    /** Why $actor cannot pay this expense by voucher, or null. */
    public function payRefusal(Expense $expense, User $actor, ?FinanceReview $review): ?string
    {
        if (! $this->applies($expense)) {
            return null;
        }
        if ((int) $expense->user_id === (int) $actor->id) {
            return 'This is your own expense. Someone else has to pay it.';
        }
        if ($expense->is_direct_payment) {
            return $this->access->can($actor, 'pay_direct') ? null : 'Direct payments are made by a Finance Manager or an admin.';
        }
        if (! $this->access->can($actor, 'settle')) {
            return 'This expense is paid by Finance.';
        }
        if ($review?->status !== FinanceReview::READY) {
            return $review?->status === FinanceReview::ON_HOLD ? 'Finance has put this expense on hold.' : 'This expense is not verified by Finance yet.';
        }
        if (Money::toCents($review->amount) !== Money::toCents($expense->amount)) {
            return 'The amount changed after Finance verified it.';
        }
        if ((int) $review->verified_by === (int) $actor->id && ! $this->samePersonAllowed((int) $expense->tenant_id)) {
            return 'You verified this expense, so a second person has to pay it.';
        }

        return null;
    }

    /** Why this reimbursement cannot be sent to payroll yet, or null. (Its payslip is checked by Finance again.) */
    public function payrollRefusal(Expense $expense): ?string
    {
        if (! $this->applies($expense)) {
            return null;
        }

        return $this->reviewOf((int) $expense->id)?->status === FinanceReview::READY ? null : 'This reimbursement is not verified by Finance yet.';
    }

    /** Why $actor cannot edit the details of ($ability settle) or void ($ability reverse) a payment, or null. */
    public function changeRefusal(Expense $expense, User $actor, string $ability): ?string
    {
        if (! $this->applies($expense)) {
            return null;
        }
        if ((int) $expense->user_id === (int) $actor->id) {
            return 'This is your own expense. Someone else has to change its payment.';
        }
        if ($this->access->can($actor, $ability)) {
            return null;
        }

        return $ability === 'reverse' ? 'Only a Finance Manager or an admin can void this payment.' : 'This payment can only be changed by Finance.';
    }

    public function samePersonAllowed(int $tenantId): bool
    {
        return $this->settings->for(Tenant::find($tenantId))['allow_same_person'];
    }

    /**
     * Keep only expenses $actor could pay now, so lists offer nothing the payment would refuse.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function limitPayable(Builder $query, User $actor): Builder
    {
        $tenantId = (int) $actor->tenant_id;

        return $this->limitTo($query, $tenantId, ! $this->access->can($actor, 'settle') ? null
            : $this->ready($tenantId)->where('user_id', '!=', $actor->id)
                ->when(! $this->samePersonAllowed($tenantId), fn ($q) => $q->where('verified_by', '!=', $actor->id)));
    }

    /**
     * Keep only expenses that may be sent to payroll.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    public function limitForPayroll(Builder $query, int $tenantId): Builder
    {
        return $this->limitTo($query, $tenantId, $this->ready($tenantId));
    }

    // ----------------------------------------------------------- keep in step

    public function onApproved(Expense $expense, ?User $actor): void
    {
        if ($this->applies($expense)) {
            $this->open($expense, $actor);
        }
    }

    public function onReturned(Expense $expense, ?User $actor, ?string $note): void
    {
        if ($this->applies($expense)) {
            $this->returnReview((int) $expense->id, $actor, $note);
        }
    }

    public function onPaid(Expense $expense, User $actor, int $cents, string $voucher, bool $fullyPaid): void
    {
        if (! $this->applies($expense)) {
            return;
        }
        $review = $this->reviewOf((int) $expense->id) ?? $this->open($expense, $actor);
        $note = $voucher.' · ₹'.Money::format($cents);
        if ($fullyPaid) {
            $this->move($review, FinanceReview::SETTLED, $expense->is_direct_payment ? 'paid_direct' : 'paid', $actor, $note);
        } else {
            $this->log($review, 'part_paid', $review->status, $review->status, $actor, $note);
        }
    }

    /** A payment was voided. Through payroll the check still stands: the reimbursement stays on its payslip. */
    public function onVoided(Expense $expense, User $actor, int $cents, ?string $voucher, string $reason, bool $viaPayroll): void
    {
        if (! $this->applies($expense)) {
            return;
        }
        $review = $this->reviewOf((int) $expense->id) ?? $this->open($expense, $actor);
        $note = trim($voucher.' · ₹'.Money::format($cents).': '.$reason, ' ·');
        if ($expense->status === Expense::STATUS_CANCELLED) { // a voided direct payment
            $this->move($review, FinanceReview::RETURNED, 'reversed', $actor, $note, FinanceReview::UNVERIFIED);
        } elseif ($viaPayroll && $review->verified_by) {
            $this->move($review, FinanceReview::READY, 'reversed', $actor, $note);
        } else {
            $this->move($review, FinanceReview::IN_REVIEW, 'reversed', $actor, $note, FinanceReview::UNVERIFIED);
        }
    }

    /** Bring approved, unpaid expenses Finance has not seen yet into the queue. */
    public function sync(int $tenantId): void
    {
        $start = $this->startMonth($tenantId);
        if ($start === null) {
            return;
        }

        Expense::where('tenant_id', $tenantId)->where('status', Expense::STATUS_APPROVED)->whereIn('requirement_type', self::TYPES)
            ->where('approved_at', '>=', $start.'-01')
            ->whereNotIn('id', FinanceReview::where('tenant_id', $tenantId)->where('subject_type', FinanceReview::EXPENSE)
                ->whereIn('status', FinanceReview::OPEN)->select('subject_id'))
            ->get()->each(fn (Expense $expense) => $this->open($expense, null));
    }

    // -------------------------------------------------------------- internals

    private function open(Expense $expense, ?User $actor): FinanceReview
    {
        return $this->openReview((int) $expense->tenant_id, (int) $expense->id,
            ['user_id' => (int) $expense->user_id, 'period' => $expense->approved_at->format('Y-m'), 'amount' => $expense->amount], $actor);
    }

    /** @return Builder<FinanceReview> */
    private function ready(int $tenantId): Builder
    {
        return FinanceReview::where('tenant_id', $tenantId)->where('subject_type', FinanceReview::EXPENSE)->where('status', FinanceReview::READY);
    }

    /**
     * @param  Builder<Expense>  $query
     * @param  Builder<FinanceReview>|null  $reviews  the reviews that qualify; null = none
     * @return Builder<Expense>
     */
    private function limitTo(Builder $query, int $tenantId, ?Builder $reviews): Builder
    {
        $start = $this->startMonth($tenantId);

        return $start === null ? $query : $query->where(fn ($q) => $q->whereNull('expenses.approved_at')
            ->orWhere('expenses.approved_at', '<', $start.'-01')
            ->when($reviews, fn ($x) => $x->orWhereIn('expenses.id', $reviews->select('subject_id'))));
    }
}
