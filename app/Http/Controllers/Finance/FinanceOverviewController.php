<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Concerns\SanitizesCsv;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\FinanceDashboard;
use App\Services\Finance\FinancePaymentHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Finance → Dashboard and Payment History (list + CSV). */
class FinanceOverviewController extends Controller
{
    use SanitizesCsv;

    private const FILTERS = ['from', 'to', 'kind', 'state', 'mode', 'search'];

    public function __construct(private FinancePaymentHistory $history)
    {
    }

    public function dashboard(FinanceDashboard $dashboard, FinanceAccess $access)
    {
        $user = Auth::user();

        return view('client.finance.dashboard', $dashboard->for($user) + ['canSettle' => $access->can($user, 'settle')]);
    }

    public function payments(Request $request, FinanceAccess $access)
    {
        $user = Auth::user();
        $filters = $request->only(self::FILTERS);
        [$from, $to] = $this->history->range($filters);

        return view('client.finance.payments', [
            'rows' => $this->history->paginate($user, $filters, (int) config('app.per_page')),
            'totals' => $this->history->totals($user, $filters),
            'kinds' => $this->history->kindsFor($user),
            'from' => $from,
            'to' => $to,
            'filters' => $filters,
            'canExport' => $access->can($user, 'export'),
            'canSettle' => $access->can($user, 'settle'),
        ]);
    }

    public function paymentsCsv(Request $request)
    {
        $user = Auth::user();
        $filters = $request->only(self::FILTERS);
        [$from, $to] = $this->history->range($filters);
        $rows = $this->history->all($user, $filters);

        app(AuditLogger::class)->record('tenant_user', $user->id, (int) $user->tenant_id, 'finance.payments_exported',
            'FinancePayments', (int) $user->tenant_id, [], ['from' => $from, 'to' => $to, 'rows' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads names correctly
            $this->writeCsvRow($out, ['Payment Date', 'Type', 'Voucher', 'Employee ID', 'Employee Name', 'Salary Month / Expense No', 'Mode', 'Reference',
                'Amount', 'Status', 'Included in Salary', 'Paid By', 'Reversed On', 'Reversed By', 'Reason']);
            foreach ($rows as $r) {
                $this->writeCsvRow($out, [$r->pay_date, ucfirst($r->kind), $r->voucher, $r->employee_code, $r->employee_name, $r->subject, $r->mode, $r->reference,
                    number_format((float) $r->amount, 2, '.', ''), ucfirst($r->state), $r->in_salary ? 'Yes' : 'No', $r->by_hr ? 'HR' : $r->paid_by_name,
                    $r->reversed_at, $r->reversed_by_name, $r->reversal_reason]);
            }
            fclose($out);
        }, "finance-payments-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
