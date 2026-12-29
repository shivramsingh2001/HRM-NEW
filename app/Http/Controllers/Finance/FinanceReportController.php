<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CompanyBranch;
use App\Models\Department;
use App\Models\ExpenseType;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FeatureService;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\FinancePaymentHistory;
use App\Services\Finance\FinancePeriod;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceReportSheets;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Finance → Reports: page, Excel and PDF (also emailed by Scheduled Reports). Figures: FinanceReportService. */
class FinanceReportController extends Controller
{
    public function __construct(private FinanceReportService $reports, private FinancePaymentHistory $history)
    {
    }

    public function index(Request $request, FinanceAccess $access, FeatureService $features)
    {
        $user = Auth::user();
        $filters = $this->reports->filters($request->query());
        $byName = fn (string $model) => $model::query()->where('tenant_id', $user->tenant_id)->orderBy('name');

        return view('client.finance.reports.index', $this->reports->report($user, $filters) + [
            'filters' => $filters,
            'kinds' => $this->reports->kinds($user, $filters),
            'allowed' => $this->history->kindsFor($user),
            'periods' => FinancePeriod::options(),
            'departments' => $byName(Department::class)->get(['id', 'name']),
            'branches' => $features->enabledForCurrentTenant('branches') ? $byName(CompanyBranch::class)->get(['id', 'name']) : collect(),
            'types' => $byName(ExpenseType::class)->get(['id', 'name', 'parent_id']),
            'employees' => $byName(User::class)->where('role', '!=', 'admin')->get(['id', 'name', 'employee_id']),
            'canExport' => $access->can($user, 'export'),
        ]);
    }

    public function excel(Request $request, FinanceReportSheets $sheets)
    {
        $filters = $this->exportFilters($request, 'excel');

        return response()->download($sheets->write(Auth::user(), $filters), $this->fileName($filters).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** `?print=1` opens in the browser, ready to print. */
    public function pdf(Request $request)
    {
        $filters = $this->exportFilters($request, 'pdf');
        $pdf = Pdf::loadView('client.finance.reports.pdf', $this->reports->report(Auth::user(), $filters)
            + ['filters' => $filters, 'company' => app('current_tenant')])->setPaper('a4', 'landscape');

        return $request->boolean('print') ? $pdf->stream($this->fileName($filters).'.pdf') : $pdf->download($this->fileName($filters).'.pdf');
    }

    /** @return array<string, mixed> */
    private function exportFilters(Request $request, string $format): array
    {
        $user = Auth::user();
        $filters = $this->reports->filters($request->query());
        abort_if($this->reports->kinds($user, $filters) === [], 403, 'You do not have finance access for this report.');
        app(AuditLogger::class)->record('tenant_user', $user->id, (int) $user->tenant_id, 'finance.report_exported', 'FinanceReport', (int) $user->tenant_id, [],
            ['format' => $format, 'period' => $filters['period']->label] + array_filter(array_diff_key($filters, ['period' => 1])));

        return $filters;
    }

    /** @param array<string, mixed> $filters */
    private function fileName(array $filters): string
    {
        $what = ['all' => 'finance', 'salary' => 'salary', 'expense' => 'expense'][$filters['type']];

        return "{$what}-report-{$filters['period']->from->toDateString()}-to-{$filters['period']->to->toDateString()}";
    }
}
