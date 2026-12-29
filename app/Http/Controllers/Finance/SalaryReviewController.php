<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Payroll\PayslipController;
use App\Models\MonthlyPayroll;
use App\Models\SalarySettlementItem;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\SalaryFinanceGate;
use App\Services\Finance\SalaryReviewService;
use App\Services\Payroll\PayslipContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Finance → Salary Check: the queue and one salary. Actions: FinanceReviewController. */
class SalaryReviewController extends FinanceReviewController
{
    public function __construct(SalaryReviewService $reviews, FinanceAccess $access)
    {
        parent::__construct($reviews, $access);
    }

    public function index(Request $request, SalaryFinanceGate $gate)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        $gate->sync($tenantId);

        return view('client.finance.salary.index', [
            'reviews' => $this->reviews->filtered($user, $request->only(self::FILTERS))
                ->with(['employee:id,name,employee_id', 'assignee:id,name', 'verifier:id,name'])
                ->orderByDesc('finance_reviews.period')->orderBy('finance_reviews.id')
                ->paginate(config('app.per_page'))->withQueryString(),
            'totals' => $this->reviews->totals($user, $request->query('month')),
            'months' => $this->reviews->visibleTo($user)->distinct()->orderByDesc('finance_reviews.period')->pluck('finance_reviews.period'),
            'assignees' => $this->reviews->assignees($tenantId),
            'startMonth' => $gate->startMonth($tenantId),
            'canAssign' => $this->access->can($user, 'assign'),
            'canSettle' => $this->access->can($user, 'settle'),
        ]);
    }

    public function show($id, PayslipContext $context)
    {
        $user = Auth::user();
        $review = $this->find($id);

        return view('client.finance.salary.show', [
            'review' => $review->load(['employee:id,name,employee_id', 'assignee:id,name', 'verifier:id,name']),
            'slip' => MonthlyPayroll::findOrFail($review->subject_id),
            'bank' => $context->bankDetails((int) $review->user_id, (int) $user->tenant_id),
            'events' => $review->events()->with('actor:id,name')->orderByDesc('id')->get(),
            'payments' => SalarySettlementItem::where('finance_review_id', $review->id)->with(['settlement', 'reverser:id,name'])->orderByDesc('id')->get(),
            'isOwn' => (int) $review->user_id === (int) $user->id,
            'canSettle' => $this->access->can($user, 'settle'),
        ]);
    }

    public function payslip($id, PayslipController $payslips)
    {
        return $payslips->generatePayslip($this->find($id)->subject_id);
    }
}
