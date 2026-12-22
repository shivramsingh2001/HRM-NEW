<?php

namespace App\Services\User;

use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Bulk "Import Employees" from an Excel (.xlsx) or CSV sheet with four
 * columns: Name, Email, Mobile No, Password. Writes `users` rows only —
 * job/personal/bank details are filled later from the employee profile.
 *
 * All-or-nothing: every row is validated first; if any row is invalid nothing
 * is imported and the per-row errors are returned.
 */
class EmployeeImportService
{
    public const MAX_ROWS = 1000;

    /** Header aliases (lower-cased, spaces/underscores/dots removed) → field. */
    private const HEADERS = [
        'name' => 'name', 'employeename' => 'name', 'fullname' => 'name',
        'email' => 'email', 'emailid' => 'email', 'emailaddress' => 'email',
        'mobileno' => 'contact', 'mobile' => 'contact', 'mobilenumber' => 'contact',
        'contact' => 'contact', 'contactno' => 'contact', 'phone' => 'contact', 'phoneno' => 'contact',
        'password' => 'password',
        // optional (manual employee ID plan, phase 4): blank = auto ID; required when the company types IDs
        'employeeid' => 'employee_id', 'empid' => 'employee_id', 'employeecode' => 'employee_id', 'empcode' => 'employee_id',
    ];

    /** Columns every file must have. */
    private const REQUIRED = ['name', 'email', 'contact', 'password'];

    private const FIELDS = ['name', 'email', 'contact', 'password', 'employee_id'];

    public function __construct(private SpreadsheetReader $reader = new SpreadsheetReader())
    {
    }

    /**
     * @return array{created:int, errors:array<int,array{row:int,messages:array<int,string>}>}
     */
    public function import(UploadedFile $file, int $tenantId): array
    {
        $rows = $this->readRows($file);
        if (empty($rows)) {
            throw new RuntimeException('The file has no employee rows.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException('Maximum ' . self::MAX_ROWS . ' employees per file.');
        }

        $errors = [];
        $seen = ['email' => [], 'contact' => [], 'employee_id' => []];
        $manual = EmployeeIdService::isManual($tenantId);

        foreach ($rows as $rowNo => $row) {
            $v = Validator::make($row, [
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255|unique:users,email',
                'contact' => 'required|digits:10|unique:users,contact',
                'password' => 'required|min:6|max:10',
            ], [], ['contact' => 'mobile no']);

            $messages = $v->fails() ? $v->errors()->all() : [];
            if ($problem = $this->employeeIdProblem($row['employee_id'], $tenantId, $manual)) {
                $messages[] = $problem;
            }

            foreach (['email' => 'Email', 'contact' => 'Mobile no', 'employee_id' => 'Employee ID'] as $field => $label) {
                $key = strtolower((string) $row[$field]);
                if ($key === '') {
                    continue;
                }
                if (isset($seen[$field][$key])) {
                    $messages[] = "{$label} is repeated in row {$seen[$field][$key]}.";
                } else {
                    $seen[$field][$key] = $rowNo;
                }
            }

            if ($messages) {
                $errors[] = ['row' => $rowNo, 'messages' => $messages];
            }
        }

        if ($errors) {
            return ['created' => 0, 'errors' => $errors];
        }

        // Audit log: every row this import writes is tagged source = import.
        app(\App\Services\Audit\AuditContext::class)->usingSource('import', fn () => DB::transaction(function () use ($rows, $tenantId) {
            $autoId = [];
            foreach ($rows as $row) {
                $user = (new User())->forceFill([
                    'name' => $row['name'],
                    'employee_id' => $row['employee_id'] !== '' ? $row['employee_id'] : null, // typed ID kept as written
                    'email' => $row['email'],
                    'contact' => $row['contact'],
                    'password' => Hash::make($row['password']),
                    'status' => 1,
                    'role' => 'employee',
                    'tenant_id' => $tenantId,
                ]);
                $user->save();
                if ($row['employee_id'] === '') {
                    $autoId[] = $user;
                }
            }

            // Auto IDs (they need the new user id) only after every typed ID is saved, so an
            // auto ID never takes one typed further down the file (generate() skips taken IDs).
            foreach ($autoId as $user) {
                EmployeeIdService::assign($user, null);
            }
        }));

        return ['created' => count($rows), 'errors' => []];
    }

    /** Null when the row's Employee ID is fine (blank allowed in auto mode), else the message. */
    private function employeeIdProblem(string $id, int $tenantId, bool $manual): ?string
    {
        if ($id === '') {
            return $manual ? 'Employee ID is required (your company enters employee IDs manually).' : null;
        }

        return EmployeeIdService::problem($tenantId, $id);
    }

    /**
     * Data rows keyed by their sheet row number (header = row 1), each with
     * name/email/contact/password/employee_id strings (employee_id '' when the column is absent).
     * Blank rows are skipped.
     *
     * @return array<int,array<string,string>>
     */
    public function readRows(UploadedFile $file): array
    {
        $sheet = $this->reader->read($file);

        if (empty($sheet)) {
            return [];
        }

        // Map columns by header; fall back to Name, Email, Mobile, Password order.
        $header = array_shift($sheet);
        $map = [];
        foreach ($header as $col => $title) {
            $key = preg_replace('/[\s_.\-]+/', '', strtolower(trim((string) $title)));
            if (isset(self::HEADERS[$key]) && !in_array(self::HEADERS[$key], $map, true)) {
                $map[$col] = self::HEADERS[$key];
            }
        }
        if (array_diff(self::REQUIRED, $map)) {
            throw new RuntimeException('Header row must have the columns: Name, Email, Mobile No, Password (Employee ID is optional).');
        }

        $rows = [];
        foreach ($sheet as $i => $cells) {
            $row = array_fill_keys(self::FIELDS, '');
            foreach ($map as $col => $field) {
                $row[$field] = trim((string) ($cells[$col] ?? ''));
            }
            if (implode('', $row) === '') {
                continue;
            }
            // Excel stores numbers like 9876543210 as "9876543210" or "9.87654321E9".
            if (is_numeric($row['contact'])) {
                $row['contact'] = number_format((float) $row['contact'], 0, '', '');
            }
            // a numeric ID typed in Excel can arrive as "1045.0"
            if (preg_match('/^\d+\.0+$/', $row['employee_id'])) {
                $row['employee_id'] = strstr($row['employee_id'], '.', true);
            }
            $rows[$i + 2] = $row;
        }

        return $rows;
    }
}
