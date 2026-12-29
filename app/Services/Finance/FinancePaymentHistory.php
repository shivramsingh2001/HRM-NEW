<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\FeatureService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finance → Payment History: every salary and expense payment of the company in
 * one list, paid by Finance or (before Finance started) by HR. A reversed or
 * voided payment stays in the list as reversed.
 *
 * Totals count money once: a reimbursement paid with the salary is already part
 * of that salary's amount, so its row is shown (`in_salary`) but never added.
 */
class FinancePaymentHistory
{
    public const SALARY = 'salary';

    public const EXPENSE = 'expense';

    public function __construct(private FinanceAccess $access, private FeatureService $features)
    {
    }

    /** @return list<string> the kinds of payment $user may see */
    public function kindsFor(User $user): array
    {
        $tenantId = (int) $user->tenant_id;

        return array_values(array_filter([
            $this->access->can($user, 'view_salary') && $this->features->enabled($tenantId, 'payroll') ? self::SALARY : null,
            $this->access->can($user, 'view_expense') && $this->features->enabled($tenantId, 'expense_management') ? self::EXPENSE : null,
        ]));
    }

    /**
     * The dates asked for; this month when they are missing or not dates.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: string}
     */
    public function range(array $filters): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
        $from = $date($filters['from'] ?? null) ?? now()->startOfMonth()->toDateString();
        $to = $date($filters['to'] ?? null) ?? max($from, now()->endOfMonth()->toDateString());

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /** @param array<string, mixed> $filters */
    public function paginate(User $user, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->withNames($this->query($user, $filters))->paginate($perPage)->withQueryString();
    }

    /** @param array<string, mixed> $filters @return Collection<int, \stdClass> */
    public function all(User $user, array $filters): Collection
    {
        return $this->withNames($this->query($user, $filters))->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total: float, salary: float, expense: float, reversed: float, with_salary: float}
     */
    public function totals(User $user, array $filters): array
    {
        $rows = $this->query($user, $filters)->groupBy('kind', 'state', 'in_salary')
            ->selectRaw('kind, state, in_salary, SUM(amount) AS total')->get();
        $sum = fn (string $state, ?string $kind, int $inSalary) => (float) $rows->where('state', $state)
            ->where('in_salary', $inSalary)->when($kind, fn ($c) => $c->where('kind', $kind))->sum('total');

        return [
            'total' => $sum('paid', null, 0),
            'salary' => $sum('paid', self::SALARY, 0),
            'expense' => $sum('paid', self::EXPENSE, 0),
            'reversed' => $sum('reversed', null, 0),
            'with_salary' => $sum('paid', self::EXPENSE, 1),
        ];
    }

    /**
     * Paid per month, oldest first, months without payments included.
     *
     * @return list<array{month: string, label: string, salary: float, expense: float}>
     */
    public function trend(User $user, int $months = 6): array
    {
        $first = now()->startOfMonth()->subMonths($months - 1);
        $rows = $this->query($user, ['from' => $first->toDateString(), 'to' => now()->endOfMonth()->toDateString(), 'state' => 'paid'])
            ->where('in_salary', 0)->groupByRaw("DATE_FORMAT(pay_date, '%Y-%m'), kind")
            ->selectRaw("DATE_FORMAT(pay_date, '%Y-%m') AS ym, kind, SUM(amount) AS total")->get();

        return array_map(function (int $i) use ($first, $rows) {
            $month = $first->copy()->addMonths($i);
            $of = fn (string $kind) => (float) $rows->where('ym', $month->format('Y-m'))->where('kind', $kind)->sum('total');

            return ['month' => $month->format('Y-m'), 'label' => $month->format('M Y'), 'salary' => $of(self::SALARY), 'expense' => $of(self::EXPENSE)];
        }, range(0, $months - 1));
    }

    /**
     * @param  array<string, mixed>  $filters  from, to, kind, state (paid / reversed), mode, search
     */
    private function query(User $user, array $filters): Builder
    {
        $tenantId = (int) $user->tenant_id;
        [$from, $to] = $this->range($filters);
        $kinds = $this->kindsFor($user);
        if (in_array($filters['kind'] ?? null, [self::SALARY, self::EXPENSE], true)) {
            $kinds = array_values(array_intersect($kinds, [$filters['kind']]));
        }

        $parts = [];
        if (in_array(self::SALARY, $kinds, true)) {
            $parts[] = $this->settledSalaries($tenantId)->whereBetween('s.payment_date', [$from, $to]);
            $parts[] = $this->salariesPaidByHr($tenantId)->whereRaw('COALESCE(m.payment_date, m.processing_date) BETWEEN ? AND ?', [$from, $to]);
        }
        if (in_array(self::EXPENSE, $kinds, true)) {
            $parts[] = $this->expenses($tenantId)->whereBetween('p.payment_date', [$from, $to]);
        }
        $union = array_shift($parts) ?? $this->expenses($tenantId)->whereRaw('1 = 0');
        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return DB::query()->fromSub($union, 'h')
            ->when(in_array($filters['state'] ?? null, ['paid', 'reversed'], true), fn ($q) => $q->where('state', $filters['state']))
            ->when(is_string($filters['mode'] ?? null) && $filters['mode'] !== '', fn ($q) => $q->where('mode', $filters['mode']))
            ->when(is_string($filters['search'] ?? null) && $filters['search'] !== '', function ($q) use ($filters, $tenantId) {
                $term = '%'.$filters['search'].'%';
                $q->where(fn ($w) => $w->where('voucher', 'like', $term)->orWhere('reference', 'like', $term)->orWhere('subject', 'like', $term)
                    ->orWhereIn('h.user_id', DB::table('users')->where('tenant_id', $tenantId)
                        ->where(fn ($u) => $u->where('name', 'like', $term)->orWhere('employee_id', 'like', $term))->select('id')));
            });
    }

    private function withNames(Builder $query): Builder
    {
        return $query->leftJoin('users as u', 'u.id', '=', 'h.user_id')->leftJoin('users as b', 'b.id', '=', 'h.paid_by')
            ->leftJoin('users as r', 'r.id', '=', 'h.reversed_by')
            ->orderByDesc('pay_date')->orderBy('kind')->orderByDesc('row_id')
            ->select('h.*', 'u.name as employee_name', 'u.employee_id as employee_code', 'b.name as paid_by_name', 'r.name as reversed_by_name');
    }

    private function settledSalaries(int $tenantId): Builder
    {
        return DB::table('salary_settlement_items as i')->join('salary_settlements as s', 's.id', '=', 'i.salary_settlement_id')
            ->where('i.tenant_id', $tenantId)
            ->selectRaw("'salary' AS kind, i.id AS row_id, s.id AS voucher_id, s.voucher_number AS voucher, i.user_id, i.payroll_month AS subject,
                s.payment_date AS pay_date, s.payment_mode AS mode, i.transaction_reference AS reference, i.amount,
                IF(i.reversed_at IS NULL, 'paid', 'reversed') AS state, 0 AS in_salary, 0 AS by_hr, s.settled_by AS paid_by,
                i.reversed_by, i.reversed_at, i.reversal_reason");
    }

    /** Paid payslips without a finance voucher: before Finance started, or paid while the module was off. */
    private function salariesPaidByHr(int $tenantId): Builder
    {
        return DB::table('monthly_payrolls as m')->where('m.tenant_id', $tenantId)->where('m.payment_status', 'paid')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('salary_settlement_items as a')->whereColumn('a.active_payroll_id', 'm.id'))
            ->selectRaw("'salary', m.id, NULL, NULL, m.user_id, m.payroll_month, COALESCE(m.payment_date, m.processing_date), m.payment_mode,
                m.transaction_reference, m.net_payable, 'paid', 0, 1, NULL, NULL, NULL, NULL");
    }

    private function expenses(int $tenantId): Builder
    {
        return DB::table('expense_payments as p')->join('expenses as e', 'e.id', '=', 'p.expense_id')
            ->leftJoin('expense_payment_batches as pb', 'pb.id', '=', 'p.batch_id')->where('p.tenant_id', $tenantId)
            ->selectRaw("'expense' AS kind, p.id AS row_id, pb.id AS voucher_id, pb.voucher_number AS voucher, e.user_id, e.expense_number AS subject,
                p.payment_date AS pay_date, CASE p.payment_mode WHEN 'bank_transfer' THEN 'Bank Transfer' WHEN 'upi' THEN 'UPI' WHEN 'cheque' THEN 'Cheque'
                WHEN 'cash' THEN 'Cash' WHEN 'payroll' THEN 'With Salary' END AS mode, p.reference_number AS reference, p.amount,
                IF(p.status = 'voided', 'reversed', 'paid') AS state, IF(p.payment_mode = 'payroll', 1, 0) AS in_salary, 0 AS by_hr, p.paid_by,
                p.voided_by AS reversed_by, p.voided_at AS reversed_at, p.void_reason AS reversal_reason");
    }
}
