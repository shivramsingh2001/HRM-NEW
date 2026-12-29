<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Concerns\SanitizesCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\ExportEmployeesRequest;
use App\Services\AuditLogger;
use App\Services\User\EmployeeExport;
use App\Services\User\EmployeeListQuery;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Employee page → download: the list as CSV, or every detail as Excel. */
class EmployeeExportController extends Controller
{
    use SanitizesCsv;

    public function __invoke(ExportEmployeesRequest $request, EmployeeExport $export, SpreadsheetWriter $excel): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        $full = $request->validated('format') === 'full';
        $private = $full && $request->boolean('private');
        $filters = array_filter($request->safe()->only(EmployeeListQuery::FILTERS), fn ($value) => (string) $value !== '');
        $selected = $request->selected();
        $ids = $export->ids($filters, $selected);
        if ($ids === []) {
            return back()->withErrors(['error' => 'No employees to download.']);
        }

        $user = Auth::user();
        app(AuditLogger::class)->record('tenant_user', (int) $user->id, (int) $user->tenant_id, 'employee.exported', null, null, [],
            ['format' => $full ? 'Excel, full details' : 'CSV list', 'employees' => count($ids), 'bank_and_id_numbers' => $private ? 'Yes' : 'No'] + ($selected ? [] : $filters));

        $name = 'employees-'.now()->format('Y-m-d');
        if ($full) {
            return response()->download($excel->write(['Employees' => iterator_to_array($export->rows($ids, true, $private), false)]), $name.'-full.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
        }

        return response()->streamDownload(function () use ($export, $ids) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names in other scripts
            foreach ($export->rows($ids, false) as $row) {
                $this->writeCsvRow($out, $row);
            }
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
