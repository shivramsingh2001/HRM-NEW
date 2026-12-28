<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetWriter;

/** The finance report as an Excel file: the tables of the page, then every payslip and expense behind them. */
class FinanceReportSheets
{
    public function __construct(private FinanceReportService $reports, private SpreadsheetWriter $writer)
    {
    }

    /**
     * @param  array<string, mixed>  $filters  from FinanceReportService::filters()
     * @return string path of a temporary file (caller deletes it)
     */
    public function write(User $user, array $filters): string
    {
        $sheets = [];
        foreach ($this->reports->report($user, $filters)['sections'] as $key => $section) {
            $sub = match ($key) {
                'employees' => 'Employee ID',
                'types' => 'Main Type',
                default => null,
            };
            $figures = fn (array $row) => array_map(fn (string $column) => (float) $row[$column], array_keys($section['columns']));
            $rows = [[$section['first'], ...($sub ? [$sub] : []), ...array_values($section['columns'])]];
            foreach ($section['rows'] as $row) {
                $rows[] = [$row['label'], ...($sub ? [$row['sub']] : []), ...$figures($row)];
            }
            $rows[] = ['Total', ...($sub ? [''] : []), ...$figures($section['totals'])];
            $sheets[$section['title']] = $rows;
        }

        $kinds = $this->reports->kinds($user, $filters);
        if (in_array(FinancePaymentHistory::SALARY, $kinds, true)) {
            $sheets['Salaries'] = $this->salaries($user, $filters);
        }
        if (in_array(FinancePaymentHistory::EXPENSE, $kinds, true)) {
            $sheets['Expenses'] = $this->expenses($user, $filters);
        }
        $sheets['About'] = [['About this report', ''], ['Period', $filters['period']->label],
            ['Figures', $filters['basis'] === FinanceReportService::PAID ? 'Money paid in the period, by payment date' : 'Belonging to the period, paid or not'],
            ['Reimbursements paid with the salary', 'Counted under expenses, not in the salary'],
            ['Company cost', 'Gross salary + employer PF and ESI + expenses'], ['Made on', now()->format('d M Y h:i A')]];

        return $this->writer->write($sheets, ['numbers' => true]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<list<string|float|null>>
     */
    private function salaries(User $user, array $filters): array
    {
        $rows = [['Employee ID', 'Employee', 'Department', 'Salary Month', 'Gross Salary', 'Deductions', 'Net Salary', 'Company Cost', 'Status', 'Paid On', 'Mode', 'Reference']];
        foreach ($this->reports->lines($user, $filters, FinancePaymentHistory::SALARY) as $l) {
            $rows[] = [$l->employee_code, $l->employee_name, $l->department_name, $l->subject, (float) $l->gross, (float) $l->deductions, (float) $l->amount,
                (float) $l->cost, ucfirst($l->status), $l->day, $l->mode, $l->reference];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<list<string|float|null>>
     */
    private function expenses(User $user, array $filters): array
    {
        $rows = [['Employee ID', 'Employee', 'Department', 'Expense No', 'Kind', 'Expense Type', $filters['basis'] === FinanceReportService::PAID ? 'Paid On' : 'Expense Date',
            'Amount', 'Paid', 'Still to Pay', 'Status', 'Mode', 'Reference']];
        foreach ($this->reports->lines($user, $filters, FinancePaymentHistory::EXPENSE) as $l) {
            $rows[] = [$l->employee_code, $l->employee_name, $l->department_name, $l->subject, ucfirst($l->detail), $l->type_name, $l->day,
                (float) $l->amount, (float) $l->paid, round((float) $l->amount - (float) $l->paid, 2), ucfirst($l->status),
                $l->mode ? ucwords(str_replace('_', ' ', $l->mode)) : '', $l->reference];
        }

        return $rows;
    }
}
