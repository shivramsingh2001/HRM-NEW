<?php

namespace App\Services\Expense;

use App\Models\ExpenseGroup;
use App\Models\ExpensePayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Rows of the Expense → Payments list. A multi-line claim (GRP-…) is ONE row holding
 * every payment of its lines (paid together or one by one); any other payment is its
 * own row. Filters apply to the payments first, so a claim row only adds up the
 * payments that match.
 */
class ExpensePaymentListService
{
    /** Row key: g<claim id> for a claim's payments, p<payment id> for the rest. */
    private const ROW_KEY = "COALESCE(CONCAT('g', expenses.expense_group_id), CONCAT('p', expense_payments.id))";

    /**
     * @param  Builder<ExpensePayment>  $scoped  payments already joined to expenses / users / batches and scoped to the viewer
     */
    public function page(Builder $scoped, Request $request, int $perPage): LengthAwarePaginator
    {
        $this->filter($scoped, $request);

        $page = (clone $scoped)
            ->selectRaw(self::ROW_KEY.' as row_key, MAX(expense_payments.created_at) as sort_at, MAX(expense_payments.id) as last_id')
            ->groupBy('row_key')
            ->orderByDesc('sort_at')->orderByDesc('last_id')
            ->paginate($perPage)->withQueryString();

        $keys = collect($page->items())->pluck('row_key');
        $groupIds = $keys->filter(fn ($k) => $k[0] === 'g')->map(fn ($k) => (int) substr($k, 1))->values();
        $paymentIds = $keys->filter(fn ($k) => $k[0] === 'p')->map(fn ($k) => (int) substr($k, 1))->values();

        $payments = (clone $scoped)
            ->select('expense_payments.*', 'pb.voucher_number', 'expenses.expense_number', 'expenses.requirement_type',
                'expenses.expense_group_id', 'users.name as employee_name', 'users.employee_id', 'users.email as employee_email')
            ->where(fn ($q) => $q->whereIn('expense_payments.id', $paymentIds)->orWhereIn('expenses.expense_group_id', $groupIds))
            ->with(['payer:id,name', 'expense.expenseType:id,name'])
            ->orderBy('expense_payments.id')
            ->get()
            ->groupBy(fn (ExpensePayment $p) => $p->getAttribute('expense_group_id') ? 'g'.$p->getAttribute('expense_group_id') : 'p'.$p->id);

        $numbers = ExpenseGroup::whereIn('id', $groupIds)->pluck('group_number', 'id');

        return $page->setCollection(
            $keys->map(fn ($key) => $this->row($key, $payments->get($key, collect()), $numbers))->values()
        );
    }

    /** @param Builder<ExpensePayment> $query */
    private function filter(Builder $query, Request $request): void
    {
        if ($request->filled('payment_mode')) {
            $query->where('expense_payments.payment_mode', $request->payment_mode);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('expense_payments.payment_date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('expense_payments.payment_date', '<=', $request->to_date);
        }
        if ($request->filled('user_id')) {
            $query->where('expenses.user_id', $request->user_id);
        }
        if (in_array($request->input('status'), ['posted', 'voided'], true)) {
            $query->where('expense_payments.status', $request->input('status'));
        }
        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('users.name', 'LIKE', $term)
                    ->orWhere('users.email', 'LIKE', $term)
                    ->orWhere('users.employee_id', 'LIKE', $term)
                    ->orWhere('expenses.expense_number', 'LIKE', $term)
                    ->orWhere('expense_payments.reference_number', 'LIKE', $term)
                    ->orWhere('pb.voucher_number', 'LIKE', $term)
                    ->orWhereIn('expenses.expense_group_id', ExpenseGroup::where('group_number', 'LIKE', $term)->select('id'));
            });
        }
    }

    /**
     * @param  Collection<int, ExpensePayment>  $payments  the row's payments (id order)
     * @param  Collection<int, string>  $numbers  claim id => GRP number
     */
    private function row(string $key, Collection $payments, Collection $numbers): object
    {
        $first = $payments->first();
        $posted = $payments->where('status', ExpensePayment::STATUS_POSTED);
        $voided = $payments->count() - $posted->count();
        $dates = $payments->pluck('payment_date')->map(fn ($d) => date('Y-m-d', strtotime((string) $d)))->unique()->sort()->values();
        $isGroup = $key[0] === 'g';

        return (object) [
            'key' => $key,
            'is_group' => $isGroup,
            'payment' => $isGroup ? null : $first,           // single row: the payment itself
            'number' => $isGroup ? ($numbers[(int) substr($key, 1)] ?? 'Claim') : ($first?->getAttribute('expense_number') ?? 'Direct Payment'),
            'requirement_type' => $first?->getAttribute('requirement_type'),
            'employee_name' => $first?->getAttribute('employee_name'),
            'employee_email' => $first?->getAttribute('employee_email'),
            'expense_ids' => $payments->pluck('expense_id')->unique()->values()->all(),
            'expense_count' => $payments->pluck('expense_id')->unique()->count(),
            'payment_count' => $payments->count(),
            // posted payments only (voided ones are kept for audit); an all-voided row shows what was voided
            'amount' => (float) ($posted->isNotEmpty() ? $posted->sum('amount') : $payments->sum('amount')),
            'date_from' => $dates->first(),
            'date_to' => $dates->last(),
            'modes' => $payments->pluck('payment_mode')->unique()->values()->all(),
            'references' => $payments->pluck('reference_number')->filter()->unique()->values()->all(),
            'vouchers' => $payments->map(fn (ExpensePayment $p) => ['number' => $p->getAttribute('voucher_number'), 'batch_id' => $p->batch_id])
                ->filter(fn ($v) => $v['number'])->unique('number')->values()->all(),
            'payers' => $payments->map(fn (ExpensePayment $p) => $p->payer?->name)->filter()->unique()->values()->all(),
            'status' => $voided === 0 ? 'posted' : ($posted->isEmpty() ? 'voided' : 'partly_voided'),
            'void_reason' => $first?->void_reason,
            // the eye-icon details of a claim row
            'lines' => $isGroup ? $payments->map(fn (ExpensePayment $p) => [
                'id' => $p->id,
                'expense_number' => $p->getAttribute('expense_number'),
                'type' => $p->expense?->expenseType?->name,
                'date' => date('d M Y', strtotime((string) $p->payment_date)),
                'amount' => number_format((float) $p->amount, 2),
                'mode' => ucwords(str_replace('_', ' ', (string) $p->payment_mode)),
                'reference' => $p->reference_number,
                'voucher' => $p->getAttribute('voucher_number'),
                'status' => $p->status,
                'void_reason' => $p->void_reason,
            ])->values()->all() : [],
        ];
    }
}
