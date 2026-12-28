<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\FileStorageException;
use App\Http\Controllers\Concerns\SanitizesCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreSalarySettlementRequest;
use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Models\SalarySettlement;
use App\Services\AuditLogger;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\FinanceException;
use App\Services\Finance\SalaryFinanceGate;
use App\Services\Finance\SalaryReviewService;
use App\Services\Finance\SalarySettlementService;
use App\Services\Finance\SalaryVoucherQuery;
use App\Services\PayrollNotificationService;
use App\Services\Storage\FileStorageService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Finance → Pay Salaries and Salary Vouchers. Rules: SalarySettlementService. */
class SalarySettlementController extends Controller
{
    use SanitizesCsv;

    public function __construct(private SalarySettlementService $settlements, private SalaryVoucherQuery $vouchers)
    {
    }

    public function create(Request $request, SalaryReviewService $reviews, SalaryFinanceGate $gate)
    {
        $user = Auth::user();
        $gate->sync((int) $user->tenant_id);
        $ready = $reviews->visibleTo($user)->where('finance_reviews.status', FinanceReview::READY);
        $months = (clone $ready)->distinct()->orderByDesc('finance_reviews.period')->pluck('finance_reviews.period');
        $month = $months->contains($request->query('month')) ? $request->query('month') : $months->first();

        return view('client.finance.salary.pay', [
            'months' => $months,
            'month' => $month,
            'readyCount' => (clone $ready)->where('finance_reviews.period', $month)->count(),
            'reviews' => $ready->where('finance_reviews.period', $month)->with(['employee:id,name,employee_id', 'verifier:id,name'])
                ->orderBy('finance_reviews.id')->limit(SalarySettlementService::MAX_LINES)->get(),
            'banks' => $this->vouchers->banks((int) $user->tenant_id, $ready->pluck('finance_reviews.user_id')->all()),
            'idempotencyKey' => (string) Str::uuid(),
            'samePerson' => app(\App\Services\Finance\FinanceSettings::class)->for(app('current_tenant'))['allow_same_person'],
        ]);
    }

    public function store(StoreSalarySettlementRequest $request): JsonResponse
    {
        try {
            $result = $this->settlements->settle(Auth::user(), $request->lines(),
                $request->safe()->only(['payment_date', 'payment_mode', 'transaction_reference', 'remarks']),
                $request->validated('idempotency_key'), $request->file('proof'));
        } catch (FinanceException|FileStorageException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        $settlement = $result['settlement'];
        if (! $result['duplicate']) {
            $this->notifyPaid($settlement);
        }

        return response()->json([
            'status' => true,
            'message' => $result['duplicate'] ? 'This payment was already saved as '.$settlement->voucher_number.'.'
                : $settlement->line_count.' '.($settlement->line_count === 1 ? 'salary' : 'salaries').' paid. Voucher '.$settlement->voucher_number.'.',
            'url' => route('finance.vouchers.show', $settlement->id),
        ]);
    }

    public function index(Request $request)
    {
        return view('client.finance.vouchers.index', [
            'vouchers' => $this->vouchers->paginate((int) Auth::user()->tenant_id, $request->only(['search', 'from', 'to']), (int) config('app.per_page')),
        ]);
    }

    public function show($id, FinanceAccess $access)
    {
        $settlement = $this->find($id);

        return view('client.finance.vouchers.show', [
            'settlement' => $settlement,
            'lines' => $this->vouchers->lines($settlement),
            'canReverse' => $access->can(Auth::user(), 'reverse'),
        ]);
    }

    public function reverse(Request $request, $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer',
        ]);

        try {
            $count = $this->settlements->reverse(Auth::user(), $this->find($id), $data['item_ids'] ?? null, $data['reason']);
        } catch (FinanceException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => true, 'message' => $count.' '.($count === 1 ? 'payment' : 'payments').' reversed and sent back to Salary Check.']);
    }

    /** Bank file: one row per payment that still stands. */
    public function csv($id)
    {
        $settlement = $this->find($id);
        $lines = $this->vouchers->lines($settlement)->whereNull('reversed_at');
        $this->logExport($settlement, 'csv', $lines->count());

        return response()->streamDownload(function () use ($settlement, $lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads names correctly
            $this->writeCsvRow($out, ['Voucher', 'Payment Date', 'Mode', 'Reference', 'Employee ID', 'Employee Name', 'Account Number', 'IFSC', 'Bank', 'Branch', 'Salary Month', 'Amount']);
            foreach ($lines as $l) {
                $this->writeCsvRow($out, [$settlement->voucher_number, $settlement->payment_date->format('Y-m-d'), $settlement->payment_mode,
                    $l->transaction_reference, $l->employee_code, $l->employee_name, $l->account_number, $l->ifsc, $l->bank_name, $l->branch_name,
                    $l->payroll_month, number_format((float) $l->amount, 2, '.', '')]);
            }
            fclose($out);
        }, $settlement->voucher_number.'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function pdf($id)
    {
        $settlement = $this->find($id);
        $lines = $this->vouchers->lines($settlement);
        $this->logExport($settlement, 'pdf', $lines->count());

        return Pdf::loadView('client.finance.vouchers.pdf', [
            'settlement' => $settlement, 'lines' => $lines, 'company' => app('current_tenant'),
        ])->setPaper('a4')->download($settlement->voucher_number.'.pdf');
    }

    public function proof($id, FileStorageService $files)
    {
        $settlement = $this->find($id);
        abort_unless((bool) $settlement->proof_path, 404);

        return $files->stream($settlement->proof_path, 'finance_proof', $settlement->proof_name);
    }

    private function find($id): SalarySettlement
    {
        return SalarySettlement::with('settler:id,name')->findOrFail($id);
    }

    private function logExport(SalarySettlement $settlement, string $format, int $lines): void
    {
        app(AuditLogger::class)->record('tenant_user', Auth::id(), (int) $settlement->tenant_id, 'finance.voucher_exported',
            'SalarySettlement', (int) $settlement->id, [], ['format' => $format, 'lines' => $lines]);
    }

    /** One push per employee, sent after the response. */
    private function notifyPaid(SalarySettlement $settlement): void
    {
        $ids = $settlement->items()->pluck('monthly_payroll_id')->all();
        $tenantId = (int) $settlement->tenant_id;
        dispatch(function () use ($ids, $tenantId) {
            $notifier = app(PayrollNotificationService::class);
            foreach (MonthlyPayroll::where('tenant_id', $tenantId)->whereIn('id', $ids)->get() as $slip) {
                $notifier->notifyStatusChange($slip, 'processed', 'paid');
            }
        })->afterResponse();
    }
}
