<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\ExpenseBatchException;
use App\Exceptions\ExpenseException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreExpensePaymentRequest;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\FinanceReview;
use App\Models\User;
use App\Services\Expense\ExpensePaymentService;
use App\Services\ExpensePaymentNotificationService;
use App\Services\Finance\ExpenseFinanceGate;
use App\Services\Finance\ExpenseReviewService;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\SalaryVoucherQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Finance → Pay Expenses. Posts the same PV vouchers as Expense → Payments,
 * through ExpensePaymentService; the voucher pages are PaymentBatchController's.
 */
class ExpenseSettlementController extends Controller
{
    private const META = ['payment_date', 'payment_mode', 'reference_number', 'remarks'];

    public function __construct(private ExpensePaymentService $payments, private ExpensePaymentNotificationService $notifier)
    {
    }

    public function create(Request $request, ExpenseReviewService $reviews, ExpenseFinanceGate $gate, FinanceAccess $access, SalaryVoucherQuery $banks)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        $gate->sync($tenantId);

        $ready = $reviews->visibleTo($user)->where('finance_reviews.status', FinanceReview::READY)
            ->whereIn('finance_reviews.subject_id', Expense::payable()->select('id')); // one sent to payroll is paid with the salary
        $people = User::whereIn('id', (clone $ready)->select('finance_reviews.user_id'))->orderBy('name')->get(['id', 'name', 'employee_id']);
        $ready->when($request->query('user_id'), fn ($q, $v) => $q->where('finance_reviews.user_id', (int) $v));
        $canDirect = $access->can($user, 'pay_direct') && $gate->startMonth($tenantId) !== null;

        return view('client.finance.expense.pay', [
            'readyCount' => (clone $ready)->count(),
            'reviews' => $rows = $ready->with(['employee:id,name,employee_id', 'verifier:id,name', 'expense.expenseType.parent', 'expense.group:id,group_number'])
                ->orderBy('finance_reviews.id')->limit(ExpensePaymentService::MAX_BATCH_LINES)->get(),
            'banks' => $banks->banks($tenantId, $rows->pluck('user_id')->all()),
            'people' => $people,
            'samePerson' => $gate->samePersonAllowed($tenantId),
            'canDirect' => $canDirect,
            'employees' => $canDirect ? User::where('tenant_id', $tenantId)->where('status', '1')->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'employee_id']) : collect(),
            'expenseTypes' => $canDirect ? ExpenseType::forPicker() : collect(),
        ]);
    }

    public function store(StoreExpensePaymentRequest $request): JsonResponse
    {
        $user = Auth::user();
        try {
            // Whole company: finance access is not limited to a team. ExpenseFinanceGate checks each expense.
            $result = $this->payments->payBatch($user, $request->lines(), $request->safe()->only(self::META), $request->validated('idempotency_key'), fn () => true);
        } catch (ExpenseBatchException $e) {
            $lines = array_map(fn ($l) => trim(($l['expense_number'] ?? '').': '.$l['message'], ': '), array_slice($e->lineErrors(), 0, 5));

            return response()->json(['status' => false, 'message' => 'Nothing was paid. '.implode(' ', $lines)], 422);
        } catch (ExpenseException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        $batch = $result['batch'];
        if (! $result['duplicate']) {
            [$payments, $expenses] = [$result['payments'], $result['expenses']];
            dispatch(fn () => $this->notifier->notifyBatchPaid($batch, $payments, $expenses, $user))->afterResponse();
        }

        return $this->paid($result['duplicate'], $batch, $batch->line_count.' '.Str::plural('expense', $batch->line_count).' paid.');
    }

    /** Money given without a request; saved as an approved, paid advance. */
    public function direct(StoreExpensePaymentRequest $request): JsonResponse
    {
        try {
            $result = $this->payments->record(Auth::user(), 'direct', $request->safe()->except('idempotency_key'), $request->validated('idempotency_key'), fn () => true);
        } catch (ExpenseException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        if (! $result['duplicate']) {
            [$expense, $payment, $remarks] = [$result['expense'], $result['payment'], $request->validated('remarks')];
            dispatch(fn () => $this->notifier->notifyPaymentCreated($expense, $payment, $remarks))->afterResponse();
        }

        return $this->paid($result['duplicate'], $result['batch'], 'Direct payment saved.');
    }

    private function paid(bool $duplicate, \App\Models\ExpensePaymentBatch $batch, string $message): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => $duplicate ? 'This payment was already saved as '.$batch->voucher_number.'.' : $message.' Voucher '.$batch->voucher_number.'.',
            'url' => route('finance.expense-vouchers.show', $batch->id),
        ]);
    }
}
