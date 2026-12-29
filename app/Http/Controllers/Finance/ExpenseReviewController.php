<?php

namespace App\Http\Controllers\Finance;

use App\Models\Expense;
use App\Services\Expense\ExpenseAttachmentService;
use App\Services\Finance\ExpenseFinanceGate;
use App\Services\Finance\ExpenseReviewService;
use App\Services\Finance\FinanceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Finance → Expense Check: the queue and one expense. Actions: FinanceReviewController. */
class ExpenseReviewController extends FinanceReviewController
{
    public function __construct(ExpenseReviewService $reviews, FinanceAccess $access)
    {
        parent::__construct($reviews, $access);
    }

    public function index(Request $request, ExpenseFinanceGate $gate)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        $gate->sync($tenantId);

        return view('client.finance.expense.index', [
            'reviews' => $this->reviews->filtered($user, $request->only(self::FILTERS))
                ->with(['employee:id,name,employee_id', 'assignee:id,name', 'verifier:id,name', 'expense.expenseType.parent', 'expense.group:id,group_number'])
                ->orderByDesc('finance_reviews.id')
                ->paginate(config('app.per_page'))->withQueryString(),
            'totals' => $this->reviews->totals($user, $request->query('month')),
            'months' => $this->reviews->visibleTo($user)->distinct()->orderByDesc('finance_reviews.period')->pluck('finance_reviews.period'),
            'assignees' => $this->reviews->assignees($tenantId),
            'startMonth' => $gate->startMonth($tenantId),
            'canAssign' => $this->access->can($user, 'assign'),
            'canSettle' => $this->access->can($user, 'settle'),
        ]);
    }

    public function show($id, ExpenseAttachmentService $attachments)
    {
        $user = Auth::user();
        $review = $this->find($id);
        $expense = Expense::with(['expenseType.parent', 'project:id,name', 'group:id,group_number', 'approver:id,name', 'attachments',
            'possibleDuplicateOf:id,expense_number', 'allPayments' => fn ($q) => $q->with(['batch:id,voucher_number', 'payer:id,name'])->orderByDesc('id')])
            ->findOrFail($review->subject_id);

        return view('client.finance.expense.show', [
            'review' => $review->load(['employee:id,name,employee_id', 'assignee:id,name', 'verifier:id,name']),
            'expense' => $expense,
            'receipts' => $attachments->receipts($expense),
            'events' => $review->events()->with('actor:id,name')->orderByDesc('id')->get(),
            'isOwn' => (int) $review->user_id === (int) $user->id,
            'canSettle' => $this->access->can($user, 'settle'),
        ]);
    }
}
