<?php

namespace App\Services\Finance;

use App\Models\FinanceReview;
use App\Models\User;
use Illuminate\Support\Collection;

/** Finance → Dashboard: what is waiting, who has it, and what was paid. Shows only what the user may open. */
class FinanceDashboard
{
    /** "In this step since": the last time the status really changed. */
    private const SINCE = '(SELECT MAX(ev.created_at) FROM finance_events ev WHERE ev.finance_review_id = finance_reviews.id AND NOT (ev.from_status <=> ev.to_status))';

    public function __construct(
        private FinanceAccess $access,
        private FinancePaymentHistory $history,
        private SalaryReviewService $salaries,
        private ExpenseReviewService $expenses,
        private SalaryFinanceGate $salaryGate,
        private ExpenseFinanceGate $expenseGate,
    ) {
    }

    /** @return array<string, mixed> the view's data */
    public function for(User $user): array
    {
        $tenantId = (int) $user->tenant_id;
        $services = $this->services($user);
        foreach (array_keys($services) as $kind) {
            ($kind === FinanceReview::SALARY ? $this->salaryGate : $this->expenseGate)->sync($tenantId);
        }
        $seesPayments = $services && $this->access->can($user, 'view_payments');

        return [
            'startMonth' => $this->salaryGate->startMonth($tenantId),
            'queues' => array_map(fn (FinanceReviewService $s) => $s->totals($user, null), $services),
            'waiting' => $this->waiting($user, $services),
            'workload' => $this->access->can($user, 'assign') ? $this->workload($user, $services) : null,
            'paid' => $seesPayments ? $this->history->totals($user, []) : null,
            'trend' => $seesPayments ? $this->history->trend($user) : null,
        ];
    }

    /** @return array<string, FinanceReviewService> kind => service */
    private function services(User $user): array
    {
        return array_intersect_key([FinanceReview::SALARY => $this->salaries, FinanceReview::EXPENSE => $this->expenses],
            array_flip($this->history->kindsFor($user)));
    }

    /**
     * The open records that have been in their step the longest.
     *
     * @param  array<string, FinanceReviewService>  $services
     * @return Collection<int, FinanceReview>
     */
    private function waiting(User $user, array $services): Collection
    {
        $rows = collect();
        foreach ($services as $service) {
            $rows = $rows->concat($service->visibleTo($user)->whereIn('finance_reviews.status', FinanceReview::OPEN)
                ->select('finance_reviews.*')->selectRaw(self::SINCE.' AS since')->withCasts(['since' => 'datetime'])
                ->with(['employee:id,name', 'assignee:id,name'])->orderBy('since')->orderBy('finance_reviews.id')->limit(8)->get());
        }

        return $rows->sortBy('since')->take(8)->values();
    }

    /**
     * Open records per person, most first; the row without a name is what nobody has yet.
     *
     * @param  array<string, FinanceReviewService>  $services
     * @return list<array{user_id: ?int, name: ?string, in_review: int, on_hold: int, ready: int, total: int}>
     */
    private function workload(User $user, array $services): array
    {
        $rows = collect();
        foreach ($services as $service) {
            $rows = $rows->concat($service->visibleTo($user)->whereIn('finance_reviews.status', FinanceReview::OPEN)
                ->groupBy('finance_reviews.assigned_to', 'finance_reviews.status')
                ->selectRaw('finance_reviews.assigned_to, finance_reviews.status, COUNT(*) AS n')->toBase()->get());
        }
        $names = User::whereIn('id', $rows->pluck('assigned_to')->filter()->unique())->pluck('name', 'id');

        return $rows->groupBy(fn ($r) => (int) $r->assigned_to)->map(fn ($group, $id) => [
            'user_id' => $id ?: null,
            'name' => $id ? ($names[$id] ?? '—') : null,
            'in_review' => (int) $group->where('status', FinanceReview::IN_REVIEW)->sum('n'),
            'on_hold' => (int) $group->where('status', FinanceReview::ON_HOLD)->sum('n'),
            'ready' => (int) $group->where('status', FinanceReview::READY)->sum('n'),
            'total' => (int) $group->sum('n'),
        ])->sortByDesc('total')->values()->all();
    }
}
