<?php

namespace App\Services\Finance;

use App\Models\ExpensePayrollLink;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finance → Reports: salary and expense figures for a period.
 *
 * Basis `paid` = money that went out in the period, by payment date. Basis
 * `period` = what belongs to the period (payslips by salary month, approved
 * expenses by expense date), paid or not.
 *
 * Money is counted once: a reimbursement paid with the salary is an expense
 * here and is taken out of the salary. Settlements move no money and stay out.
 * `cost` is what the company spends: gross salary + employer PF and ESI, and
 * the expenses.
 */
class FinanceReportService
{
    public const PAID = 'paid';

    public const PERIOD = 'period';

    private const HEADINGS = ['salary' => 'Net Salary', 'expense' => 'Expenses', 'total' => 'Total', 'paid' => 'Paid', 'due' => 'Still to Pay', 'cost' => 'Company Cost'];

    private const SUMS = "SUM(IF(h.kind = 'salary', h.amount, 0)) AS salary, SUM(IF(h.kind = 'expense', h.amount, 0)) AS expense,
        SUM(h.amount) AS total, SUM(h.paid) AS paid, SUM(h.amount - h.paid) AS due, SUM(h.cost) AS cost";

    /** The department and branch an employee has now (one job row per employee). */
    private const JOB = '(SELECT MIN(jx.id) FROM user_job_details jx WHERE jx.user_id = h.user_id)';

    public function __construct(private FinancePaymentHistory $history)
    {
    }

    /**
     * The filters in one clean shape; anything unknown falls back to "all".
     *
     * @param  array<string, mixed>  $input
     * @return array{type: string, basis: string, status: string, period: FinancePeriod, department_id: int, branch_id: int, user_id: int, category_id: int}
     */
    public function filters(array $input): array
    {
        $pick = fn (string $key, array $allowed) => in_array($input[$key] ?? null, $allowed, true) ? $input[$key] : $allowed[0];
        $id = fn (string $key) => is_scalar($input[$key] ?? null) ? max(0, (int) $input[$key]) : 0;
        $basis = $pick('basis', [self::PAID, self::PERIOD]);

        return [
            'type' => $pick('type', ['all', FinancePaymentHistory::SALARY, FinancePaymentHistory::EXPENSE]),
            'basis' => $basis,
            'status' => $basis === self::PERIOD ? $pick('status', ['all', 'paid', 'due']) : 'all',
            'period' => FinancePeriod::from($input['period'] ?? null, $input['start_date'] ?? null, $input['end_date'] ?? null),
            'department_id' => $id('department_id'),
            'branch_id' => $id('branch_id'),
            'user_id' => $id('user_id'),
            'category_id' => $id('category_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  from filters()
     * @return list<string> what the report covers; empty when the user may not see it. An expense type has no salaries.
     */
    public function kinds(User $user, array $filters): array
    {
        $kinds = $this->history->kindsFor($user);
        $only = $filters['type'] === 'all' && $filters['category_id'] ? FinancePaymentHistory::EXPENSE : $filters['type'];

        return $only === 'all' ? $kinds : array_values(array_intersect($kinds, [$only]));
    }

    /**
     * Totals and the tables, the same for the page, the PDF and the Excel file.
     *
     * @param  array<string, mixed>  $filters  from filters()
     * @return array{totals: array<string, float>, sections: array<string, array{title: string, first: string, columns: array<string, string>, rows: list<array<string, mixed>>, totals: array<string, float>}>}
     */
    public function report(User $user, array $filters): array
    {
        $kinds = $this->kinds($user, $filters);
        $columns = $this->columns($kinds, $filters['basis']);
        $rows = fn (string $name, string $label, string $sub, string $group, string $order, ?string $kind = null) => $this->numbers(
            $this->query($user, $filters)->leftJoin('user_job_details as j', 'j.id', '=', DB::raw(self::JOB))
                ->leftJoin('departments as d', 'd.id', '=', 'j.department')->leftJoin('users as u', 'u.id', '=', 'h.user_id')
                ->leftJoin('expense_types as t', 't.id', '=', 'h.category_id')->leftJoin('expense_types as tp', 'tp.id', '=', 't.parent_id')
                ->when($kind, fn ($q) => $q->where('h.kind', $kind))
                ->groupByRaw($group)->orderByRaw($order)->selectRaw("{$label} AS label, {$sub} AS sub, ".self::SUMS)->get(), $name);

        $all = $this->numbers($this->query($user, $filters)->selectRaw("'' AS label, '' AS sub, ".self::SUMS)->get());
        $totals = array_intersect_key($all[0], self::HEADINGS);
        $sections = [
            'months' => ['title' => 'By Month', 'first' => 'Month', 'columns' => $columns, 'totals' => $totals,
                'rows' => $rows('months', 'h.ym', "''", 'h.ym', 'h.ym')],
            'departments' => ['title' => 'By Department', 'first' => 'Department', 'columns' => $columns, 'totals' => $totals,
                'rows' => $rows('departments', "COALESCE(MAX(d.name), 'No department')", "''", 'd.id', 'total DESC, label')],
        ];
        if (in_array(FinancePaymentHistory::EXPENSE, $kinds, true)) {
            $types = $rows('types', "COALESCE(MAX(t.name), 'No type')", "COALESCE(MAX(tp.name), '')", 'h.category_id', 'total DESC, label', FinancePaymentHistory::EXPENSE);
            $sections['types'] = ['title' => 'By Expense Type', 'first' => 'Expense Type', 'rows' => $types,
                'columns' => $this->columns([FinancePaymentHistory::EXPENSE], $filters['basis']),
                'totals' => array_map(fn ($key) => round(array_sum(array_column($types, $key)), 2), array_combine(array_keys(self::HEADINGS), array_keys(self::HEADINGS)))];
        }
        $sections['employees'] = ['title' => 'By Employee', 'first' => 'Employee', 'columns' => $columns, 'totals' => $totals,
            'rows' => $rows('employees', "COALESCE(MAX(u.name), '—')", "COALESCE(MAX(u.employee_id), '')", 'h.user_id', 'total DESC, label')];

        return ['totals' => $totals, 'sections' => $sections];
    }

    /**
     * Every payslip and expense behind the figures.
     *
     * @param  array<string, mixed>  $filters  from filters()
     * @return Collection<int, \stdClass>
     */
    public function lines(User $user, array $filters, string $kind): Collection
    {
        return $this->query($user, $filters)->where('h.kind', $kind)
            ->leftJoin('user_job_details as j', 'j.id', '=', DB::raw(self::JOB))->leftJoin('departments as d', 'd.id', '=', 'j.department')
            ->leftJoin('users as u', 'u.id', '=', 'h.user_id')->leftJoin('expense_types as t', 't.id', '=', 'h.category_id')
            ->orderBy('h.ym')->orderBy('u.name')->orderBy('h.row_id')
            ->get(['h.*', 'u.name as employee_name', 'u.employee_id as employee_code', 'd.name as department_name', 't.name as type_name']);
    }

    /**
     * @param  list<string>  $kinds
     * @return array<string, string> column => heading
     */
    private function columns(array $kinds, string $basis): array
    {
        $salary = in_array(FinancePaymentHistory::SALARY, $kinds, true);

        return array_filter(self::HEADINGS, fn (string $key) => match ($key) {
            'salary', 'expense' => in_array($key, $kinds, true),
            'total' => count($kinds) > 1,
            'paid', 'due' => $basis === self::PERIOD,
            default => $salary,
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return list<array<string, mixed>>
     */
    private function numbers(Collection $rows, string $section = ''): array
    {
        return $rows->map(function ($row) use ($section) {
            $out = ['label' => $section === 'months' ? \Carbon\Carbon::createFromFormat('!Y-m', $row->label)->format('M Y') : $row->label, 'sub' => $row->sub];
            foreach (array_keys(self::HEADINGS) as $key) {
                $out[$key] = round((float) $row->{$key}, 2);
            }

            return $out;
        })->values()->all();
    }

    /** @param array<string, mixed> $filters */
    private function query(User $user, array $filters): Builder
    {
        $tenantId = (int) $user->tenant_id;
        $kinds = $this->kinds($user, $filters);
        $parts = [];
        if (in_array(FinancePaymentHistory::SALARY, $kinds, true)) {
            $parts[] = $this->salaries($tenantId, $filters['basis'], $filters['period']);
        }
        if (in_array(FinancePaymentHistory::EXPENSE, $kinds, true)) {
            $parts[] = $filters['basis'] === self::PAID ? $this->expensePayments($tenantId, $filters['period']) : $this->approvedExpenses($tenantId, $filters['period']);
        }
        $union = array_shift($parts) ?? $this->expensePayments($tenantId, $filters['period'])->whereRaw('1 = 0');
        foreach ($parts as $part) {
            $union->unionAll($part);
        }
        $inJob = fn (string $column, int $id) => fn ($q) => $q->select('user_id')->from('user_job_details')->where('tenant_id', $tenantId)->where($column, $id);

        return DB::query()->fromSub($union, 'h')
            ->when($filters['status'] === 'paid', fn ($q) => $q->whereColumn('h.paid', '>=', 'h.amount'))
            ->when($filters['status'] === 'due', fn ($q) => $q->whereColumn('h.paid', '<', 'h.amount'))
            ->when($filters['user_id'], fn ($q, $id) => $q->where('h.user_id', $id))
            ->when($filters['department_id'], fn ($q, $id) => $q->whereIn('h.user_id', $inJob('department', $id)))
            ->when($filters['branch_id'], fn ($q, $id) => $q->whereIn('h.user_id', $inJob('branch_id', $id)))
            ->when($filters['category_id'] && $filters['type'] !== FinancePaymentHistory::SALARY, fn ($q) => $q->whereIn('h.category_id',
                fn ($t) => $t->select('id')->from('expense_types')->where('tenant_id', $tenantId)
                    ->where(fn ($w) => $w->where('id', $filters['category_id'])->orWhere('parent_id', $filters['category_id']))));
    }

    private function salaries(int $tenantId, string $basis, FinancePeriod $period): Builder
    {
        $inSalary = DB::table('expense_payroll_links')->where('tenant_id', $tenantId)->whereNotNull('monthly_payroll_id')
            ->whereIn('status', [ExpensePayrollLink::LINKED, ExpensePayrollLink::PAID])
            ->groupBy('monthly_payroll_id')->selectRaw('monthly_payroll_id, SUM(amount) AS amount');
        $paidOn = 'COALESCE(m.payment_date, m.processing_date)';
        $net = '(m.net_payable - COALESCE(l.amount, 0))';

        return DB::table('monthly_payrolls as m')->leftJoinSub($inSalary, 'l', 'l.monthly_payroll_id', '=', 'm.id')->where('m.tenant_id', $tenantId)
            ->when($basis === self::PAID,
                fn ($q) => $q->where('m.payment_status', 'paid')->whereRaw("{$paidOn} BETWEEN ? AND ?", [$period->from->toDateString(), $period->to->toDateString()]),
                fn ($q) => $q->where('m.payment_status', '!=', 'cancelled')->whereBetween('m.payroll_month', [$period->from->format('Y-m'), $period->to->format('Y-m')]))
            ->selectRaw("'salary' AS kind, m.id AS row_id, m.user_id, NULL AS category_id, m.payroll_month AS subject, NULL AS detail,
                ".($basis === self::PAID ? "DATE_FORMAT({$paidOn}, '%Y-%m')" : 'm.payroll_month')." AS ym,
                IF(m.payment_status = 'paid', {$paidOn}, NULL) AS day, m.payment_mode AS mode, m.transaction_reference AS reference,
                {$net} AS amount, IF(m.payment_status = 'paid', {$net}, 0) AS paid,
                m.gross_earnings - COALESCE(l.amount, 0) + m.employer_provident_fund + m.employer_esi AS cost,
                m.gross_earnings - COALESCE(l.amount, 0) AS gross, m.total_deductions AS deductions, m.payment_status AS status");
    }

    private function expensePayments(int $tenantId, FinancePeriod $period): Builder
    {
        return DB::table('expense_payments as p')->join('expenses as e', 'e.id', '=', 'p.expense_id')
            ->where('p.tenant_id', $tenantId)->where('p.status', 'posted')
            ->whereBetween('p.payment_date', [$period->from->toDateString(), $period->to->toDateString()])
            ->selectRaw("'expense' AS kind, p.id AS row_id, e.user_id, e.expense_type AS category_id, e.expense_number AS subject, e.requirement_type AS detail,
                DATE_FORMAT(p.payment_date, '%Y-%m') AS ym, p.payment_date AS day, IF(p.payment_mode = 'payroll', 'with salary', p.payment_mode) AS mode,
                p.reference_number AS reference, p.amount, p.amount AS paid, p.amount AS cost, NULL AS gross, NULL AS deductions, 'paid' AS status");
    }

    private function approvedExpenses(int $tenantId, FinancePeriod $period): Builder
    {
        return DB::table('expenses as e')->where('e.tenant_id', $tenantId)->whereNull('e.deleted_at')->whereNull('e.withdrawn_at')
            ->whereIn('e.status', ['approved', 'complete'])->whereIn('e.requirement_type', ['advance', 'reimbursement'])
            ->whereRaw('COALESCE(e.date, DATE(e.approved_at), DATE(e.created_at)) BETWEEN ? AND ?', [$period->from->toDateString(), $period->to->toDateString()])
            ->selectRaw("'expense' AS kind, e.id AS row_id, e.user_id, e.expense_type AS category_id, e.expense_number AS subject, e.requirement_type AS detail,
                DATE_FORMAT(COALESCE(e.date, e.approved_at, e.created_at), '%Y-%m') AS ym, COALESCE(e.date, DATE(e.approved_at), DATE(e.created_at)) AS day,
                NULL AS mode, NULL AS reference, e.amount, e.paid_amount AS paid, e.amount AS cost, NULL AS gross, NULL AS deductions,
                IF(e.paid_amount >= e.amount, 'paid', IF(e.paid_amount > 0, 'partly paid', 'not paid')) AS status");
    }
}
