<?php

namespace App\Services\Finance;

use App\Models\FinanceMember;
use App\Models\FinanceReview;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finance → Salary Check / Expense Check: who sees which records, and the
 * verify / hold / release / assign steps. Works on many rows at once; rows that
 * may not move are skipped with a reason. The children say what a record is.
 */
abstract class FinanceReviewService
{
    public function __construct(protected FinanceAccess $access, protected FinanceGate $gate)
    {
    }

    /** FinanceReview::SALARY or FinanceReview::EXPENSE */
    abstract protected function subjectType(): string;

    /** "salary" / "expense", as the user reads it */
    abstract public function noun(): string;

    /** Why the record is no longer what Finance looked at, or null. */
    abstract public function problem(FinanceReview $review): ?string;

    /**
     * Lock the records themselves, before their reviews: payroll and expense
     * code locks in that order too, so the two never wait for each other.
     *
     * @param  array<int, int>  $subjectIds
     */
    abstract public function lockSubjects(array $subjectIds): void;

    /** Only finance members who can open this kind of record. @param Builder<FinanceMember> $members */
    abstract protected function limitAssignees(Builder $members): void;

    /** Search beyond the employee's name and ID. @param Builder<FinanceReview> $query */
    protected function orSearch(Builder $query, string $term): void
    {
    }

    /** SQL for the amount the cards add up. */
    protected function amountSql(): string
    {
        return 'finance_reviews.amount';
    }

    /** Why it cannot be put on hold, or null. */
    protected function holdProblem(FinanceReview $review): ?string
    {
        return null;
    }

    public function own(): string
    {
        return 'your own '.$this->noun().' — someone else has to handle it';
    }

    /**
     * Admin and Finance Manager: every record in Finance. Finance Employee: the
     * ones assigned to them, plus those ready to pay if they may settle.
     *
     * @return Builder<FinanceReview>
     */
    public function visibleTo(User $user): Builder
    {
        $query = FinanceReview::where('finance_reviews.tenant_id', $user->tenant_id)
            ->where('finance_reviews.subject_type', $this->subjectType())
            ->where('finance_reviews.status', '!=', FinanceReview::RETURNED);

        if ($this->access->can($user, 'assign')) {
            return $query;
        }
        $settles = $this->access->can($user, 'settle');

        return $query->where(fn ($q) => $q->where('finance_reviews.assigned_to', $user->id)
            ->when($settles, fn ($x) => $x->orWhere('finance_reviews.status', FinanceReview::READY)));
    }

    /**
     * @param  array<string, mixed>  $filters  search, month, status (open / all / one status), assigned_to (id / none)
     * @return Builder<FinanceReview>
     */
    public function filtered(User $user, array $filters): Builder
    {
        $status = $filters['status'] ?? 'open';

        return $this->visibleTo($user)
            ->when($filters['month'] ?? null, fn ($q, $v) => $q->where('finance_reviews.period', $v))
            ->when($status === 'open', fn ($q) => $q->whereIn('finance_reviews.status', FinanceReview::OPEN))
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('finance_reviews.status', $status))
            ->when($filters['assigned_to'] ?? null, fn ($q, $v) => $v === 'none'
                ? $q->whereNull('finance_reviews.assigned_to') : $q->where('finance_reviews.assigned_to', (int) $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(function ($w) use ($user, $v) {
                $w->whereIn('finance_reviews.user_id', User::where('tenant_id', $user->tenant_id)
                    ->where(fn ($u) => $u->where('name', 'like', "%{$v}%")->orWhere('employee_id', 'like', "%{$v}%"))->select('id'));
                $this->orSearch($w, $v);
            }));
    }

    /** @return array<string, array{count: int, amount: float}> totals per status for the cards */
    public function totals(User $user, ?string $month): array
    {
        $rows = $this->visibleTo($user)->when($month, fn ($q) => $q->where('finance_reviews.period', $month))
            ->groupBy('finance_reviews.status')
            ->selectRaw('finance_reviews.status, COUNT(*) AS n, SUM('.$this->amountSql().') AS total')
            ->toBase()->get()->keyBy('status');

        return collect([...FinanceReview::OPEN, FinanceReview::SETTLED])
            ->mapWithKeys(fn ($s) => [$s => ['count' => (int) ($rows[$s]->n ?? 0), 'amount' => (float) ($rows[$s]->total ?? 0)]])->all();
    }

    /** @return Collection<int, User> people a record can be given to */
    public function assignees(int $tenantId): Collection
    {
        return User::where('tenant_id', $tenantId)->where('status', '1')->whereIn('role', FinanceAccess::ELIGIBLE_ROLES)
            ->whereIn('id', FinanceMember::where('tenant_id', $tenantId)->where('status', 'active')
                ->tap(fn ($q) => $this->limitAssignees($q))->select('user_id'))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** @param array<int, int|string> $ids @return array{done: int, skipped: list<string>} */
    public function verify(array $ids, User $actor): array
    {
        return $this->each($ids, $actor, function (FinanceReview $review) use ($actor) {
            if ($review->status !== FinanceReview::IN_REVIEW) {
                return 'is '.$review->label().', not in review';
            }
            if ($problem = $this->problem($review)) {
                return $problem;
            }
            $this->gate->move($review, FinanceReview::READY, 'verified', $actor, null, ['verified_by' => $actor->id, 'verified_at' => now()]);

            return null;
        });
    }

    /** @param array<int, int|string> $ids @return array{done: int, skipped: list<string>} */
    public function hold(array $ids, string $reason, User $actor): array
    {
        return $this->each($ids, $actor, function (FinanceReview $review) use ($reason, $actor) {
            if (! in_array($review->status, [FinanceReview::IN_REVIEW, FinanceReview::READY], true)) {
                return 'is '.$review->label();
            }
            if ($problem = $this->holdProblem($review)) {
                return $problem;
            }
            $this->gate->move($review, FinanceReview::ON_HOLD, 'held', $actor, $reason,
                ['hold_reason' => $reason] + FinanceReview::UNVERIFIED);

            return null;
        });
    }

    /** @param array<int, int|string> $ids @return array{done: int, skipped: list<string>} */
    public function release(array $ids, User $actor): array
    {
        return $this->each($ids, $actor, function (FinanceReview $review) use ($actor) {
            if ($review->status !== FinanceReview::ON_HOLD) {
                return 'is not on hold';
            }
            $this->gate->move($review, FinanceReview::IN_REVIEW, 'released', $actor, null, ['hold_reason' => null]);

            return null;
        });
    }

    /** @param array<int, int|string> $ids @return array{done: int, skipped: list<string>} */
    public function assign(array $ids, ?int $userId, User $actor): array
    {
        $assignee = $userId ? $this->assignees((int) $actor->tenant_id)->firstWhere('id', $userId) : null;
        if ($userId && ! $assignee) {
            throw new FinanceException('Choose someone from the finance team who may see this.');
        }

        return $this->each($ids, $actor, function (FinanceReview $review) use ($assignee, $actor) {
            if ($review->status === FinanceReview::SETTLED) {
                return 'is already paid';
            }
            if ($assignee && (int) $review->user_id === (int) $assignee->id) {
                return 'is the assignee\'s own '.$this->noun();
            }
            $review->update(['assigned_to' => $assignee?->id]);
            $this->gate->log($review, 'assigned', $review->status, $review->status, $actor, $assignee ? 'To '.$assignee->name : 'Unassigned');

            return null;
        }, ownAllowed: true);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @param  Closure(FinanceReview): ?string  $step  null = done, text = why it was skipped
     * @return array{done: int, skipped: list<string>}
     */
    private function each(array $ids, User $actor, Closure $step, bool $ownAllowed = false): array
    {
        return DB::transaction(function () use ($ids, $actor, $step, $ownAllowed) {
            $this->lockSubjects($this->visibleTo($actor)->whereIn('finance_reviews.id', $ids)->pluck('finance_reviews.subject_id')->all());
            $reviews = $this->visibleTo($actor)->whereIn('finance_reviews.id', $ids)->orderBy('finance_reviews.id')->lockForUpdate()->get();
            $names = User::whereIn('id', $reviews->pluck('user_id'))->pluck('name', 'id');
            $done = 0;
            $skipped = [];
            foreach ($reviews as $review) {
                $why = ! $ownAllowed && (int) $review->user_id === (int) $actor->id ? 'is '.$this->own() : $step($review);
                if ($why === null) {
                    $done++;
                } else {
                    $skipped[] = ($names[$review->user_id] ?? 'Employee').' ('.$why.')';
                }
            }

            return ['done' => $done, 'skipped' => $skipped];
        });
    }
}
