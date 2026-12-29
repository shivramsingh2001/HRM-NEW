<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\User\EmployeeIdService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

/**
 * "Import Employees" on the employee list (UserController::importEmployees +
 * EmployeeImportService): users-table-only bulk import from .xlsx / .csv.
 * Shared dev DB — every imported user is removed in tearDown.
 */
class EmployeeImportTest extends TestCase
{
    private User $admin;
    private string $tag;
    private ?string $originalMode = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tag = uniqid();
        // the employee ID mode decides whether the Employee ID column is required (phase 4)
        if (\Schema::hasColumn('tenants', 'employee_id_mode')) {
            $this->originalMode = \DB::table('tenants')->where('id', $this->admin->tenant_id)->value('employee_id_mode');
            $this->setMode('auto');
        }
    }

    private function setMode(string $mode): void
    {
        \DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['employee_id_mode' => $mode]);
    }

    protected function tearDown(): void
    {
        $ids = User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->pluck('id');
        // imports also write personal details + address (full-details plan, phase 4)
        \DB::table('user_basic_details')->whereIn('user_id', $ids)->delete();
        \DB::table('user_locations')->whereIn('user_id', $ids)->delete();
        \DB::table('audit_logs')->where(fn ($q) => $q->whereIn('subject_user_id', $ids)
            ->orWhere(fn ($q) => $q->where('entity_type', 'users')->whereIn('entity_id', $ids)))->delete();
        User::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete();
        if ($this->originalMode !== null) {
            $this->setMode($this->originalMode);
        }
        parent::tearDown();
    }

    private function rows(): array
    {
        return [
            ['Name', 'Email', 'Mobile No', 'Password'],
            ['Import One', "one.{$this->tag}@phpunit.test", $this->mobile(), 'secret1'],
            ['Import Two', "two.{$this->tag}@phpunit.test", $this->mobile(), 'secret2'],
        ];
    }

    private function mobile(): string
    {
        do {
            $m = (string) random_int(6000000000, 9999999999);
        } while (User::withoutGlobalScopes()->where('contact', $m)->exists());

        return $m;
    }

    private function csv(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
        $h = fopen($path, 'w');
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        fclose($h);

        return new UploadedFile($path, 'employees.csv', 'text/csv', null, true);
    }

    /** Minimal real .xlsx: shared strings for text, a numeric cell for the mobile. */
    private function xlsx(array $rows): UploadedFile
    {
        $strings = [];
        $sheetRows = '';
        foreach ($rows as $i => $r) {
            $cells = '';
            foreach ($r as $c => $value) {
                $ref = chr(65 + $c) . ($i + 1);
                if ($i > 0 && $c === 2) {
                    $cells .= "<c r=\"{$ref}\"><v>{$value}</v></c>";
                } else {
                    $strings[] = htmlspecialchars($value);
                    $cells .= "<c r=\"{$ref}\" t=\"s\"><v>" . (count($strings) - 1) . '</v></c>';
                }
            }
            $sheetRows .= '<row r="' . ($i + 1) . "\">{$cells}</row>";
        }

        $path = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . implode('', array_map(fn ($s) => "<si><t>{$s}</t></si>", $strings)) . '</sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $sheetRows . '</sheetData></worksheet>');
        $zip->close();

        return new UploadedFile($path, 'employees.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function assertImported(array $rows): void
    {
        foreach (array_slice($rows, 1) as [$name, $email, $mobile, $password]) {
            $user = User::withoutGlobalScopes()->where('email', $email)->firstOrFail();
            $this->assertSame($name, $user->name);
            $this->assertSame($mobile, (string) $user->contact);
            $this->assertSame((int) $this->admin->tenant_id, (int) $user->tenant_id);
            $this->assertSame('employee', $user->role);
            $this->assertSame(1, (int) $user->status);
            $this->assertSame(EmployeeIdService::generate($user->tenant_id, $user->id), $user->employee_id);
            $this->assertTrue(\Hash::check($password, $user->password));
        }
    }

    public function test_imports_users_from_csv(): void
    {
        $rows = $this->rows();
        $this->actingAs($this->admin)
            ->post(route('employee.import'), ['file' => $this->csv($rows)])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertImported($rows);
    }

    public function test_imports_users_from_xlsx_with_numeric_mobile(): void
    {
        $rows = $this->rows();
        $this->actingAs($this->admin)
            ->post(route('employee.import'), ['file' => $this->xlsx($rows)])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertImported($rows);
    }

    public function test_any_invalid_row_imports_nothing_and_reports_rows(): void
    {
        $rows = $this->rows();
        $rows[] = ['Dup Email', $rows[1][1], $this->mobile(), 'secret3'];     // repeated email
        $rows[] = ['', "bad.{$this->tag}@phpunit.test", '123', 'x'];           // missing name, bad mobile, short password

        $res = $this->actingAs($this->admin)
            ->postJson(route('employee.import'), ['file' => $this->csv($rows)])
            ->assertStatus(422)->assertJson(['success' => false]);

        $this->assertEqualsCanonicalizing([4, 5], array_column($res->json('errors'), 'row'));
        $this->assertSame(0, User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->count());
    }

    public function test_template_download_and_role_gate(): void
    {
        $this->actingAs($this->admin)->get(route('employee.import.template'))
            ->assertOk()->assertHeader('content-disposition');

        $employee = User::withoutGlobalScopes()->where('role', 'employee')->where('status', 1)->where('tenant_id', $this->admin->tenant_id)->first();
        if ($employee) {
            $this->actingAs($employee)->post(route('employee.import'), ['file' => $this->csv($this->rows())]);
            $this->assertSame(0, User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->count());
        }
    }
    // ------------------------------------------------------------- Employee ID column (manual employee ID plan, phase 4)

    private function import(array $rows)
    {
        return $this->actingAs($this->admin)->postJson(route('employee.import'), ['file' => $this->csv($rows)]);
    }

    private function idOf(string $email): ?string
    {
        return User::withoutGlobalScopes()->where('email', $email)->value('employee_id');
    }

    public function test_typed_ids_are_kept_and_blank_ones_are_generated(): void
    {
        $typed = 'ZQM-' . random_int(10000, 99999);
        $rows = [
            ['Name', 'Email', 'Mobile No', 'Password', 'Employee ID'],
            ['Import One', "one.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', $typed],
            ['Import Two', "two.{$this->tag}@phpunit.test", $this->mobile(), 'secret2', ''],
            ['Import Three', "three.{$this->tag}@phpunit.test", $this->mobile(), 'secret3', '1045' . random_int(100, 999) . '.0'],
        ];
        $this->import($rows)->assertOk()->assertJson(['success' => true]);

        $this->assertSame($typed, $this->idOf($rows[1][1]));
        $two = User::withoutGlobalScopes()->where('email', $rows[2][1])->firstOrFail();
        $this->assertSame(EmployeeIdService::generate($two->tenant_id, $two->id), $two->employee_id);
        $this->assertSame(substr($rows[3][4], 0, -2), $this->idOf($rows[3][1]), 'Excel "1045.0" is saved as 1045');
    }

    public function test_a_typed_id_equal_to_an_earlier_rows_auto_id_does_not_clash(): void
    {
        // Work out the id the next user gets (auto-increment ids are never reused).
        $probe = (int) \DB::table('users')->insertGetId(['name' => 'probe', 'email' => "probe.{$this->tag}@phpunit.test", 'password' => 'x', 'tenant_id' => $this->admin->tenant_id, 'status' => 0]);
        \DB::table('users')->where('id', $probe)->delete();
        $padding = (int) config('employee_id.padding_length', 6);
        $autoOfRow2 = EmployeeIdService::prefixFor($this->admin->tenant_id) . str_pad((string) ($probe + 1), $padding, '0', STR_PAD_LEFT);

        $rows = [
            ['Name', 'Email', 'Mobile No', 'Password', 'Employee ID'],
            ['Import One', "one.{$this->tag}@phpunit.test", $this->mobile(), 'secret1', ''],          // gets user id probe+1
            ['Import Two', "two.{$this->tag}@phpunit.test", $this->mobile(), 'secret2', $autoOfRow2], // typed = row 2's plain auto ID
        ];
        $this->import($rows)->assertOk()->assertJson(['success' => true]);

        $this->assertSame($autoOfRow2, $this->idOf($rows[2][1]), 'the typed ID is kept');
        $this->assertSame($autoOfRow2 . '-1', $this->idOf($rows[1][1]), 'the auto ID steps aside');
    }

    public function test_bad_repeated_or_taken_ids_import_nothing(): void
    {
        $taken = User::withoutGlobalScopes()->where('tenant_id', $this->admin->tenant_id)->whereNotNull('employee_id')->where('employee_id', '!=', '')->value('employee_id');
        $dup = 'ZQR-' . random_int(10000, 99999);
        $rows = [
            ['Employee ID', 'Name', 'Email', 'Mobile No', 'Password'],
            [$dup, 'Import One', "one.{$this->tag}@phpunit.test", $this->mobile(), 'secret1'],
            [strtolower($dup), 'Import Two', "two.{$this->tag}@phpunit.test", $this->mobile(), 'secret2'],   // row 3: repeated (any case)
            ['AB 12', 'Import Three', "three.{$this->tag}@phpunit.test", $this->mobile(), 'secret3'],         // row 4: bad format
        ];
        if ($taken) {
            $rows[] = [strtolower($taken), 'Import Four', "four.{$this->tag}@phpunit.test", $this->mobile(), 'secret4']; // row 5: used in the company
        }
        $errors = collect($this->import($rows)->assertStatus(422)->json('errors'))->keyBy('row');

        $this->assertStringContainsString('Employee ID is repeated in row 2', implode(' ', $errors[3]['messages']));
        $this->assertSame([EmployeeIdService::FORMAT_MESSAGE], $errors[4]['messages']);
        if ($taken) {
            $this->assertStringContainsString('already used by', implode(' ', $errors[5]['messages']));
        }
        $this->assertFalse($errors->has(2));
        $this->assertSame(0, User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->count());
    }

    public function test_an_id_used_in_another_company_imports_nothing(): void
    {
        // employee IDs are unique across ALL companies; another company's employee is never named
        $taken = User::withoutGlobalScopes()->where('tenant_id', '!=', $this->admin->tenant_id)->whereNotNull('employee_id')->where('employee_id', '!=', '')->value('employee_id');
        if (! $taken) {
            $this->markTestSkipped('no employee with an ID in another company');
        }
        $rows = [
            ['Employee ID', 'Name', 'Email', 'Mobile No', 'Password'],
            [$taken, 'Import One', "one.{$this->tag}@phpunit.test", $this->mobile(), 'secret1'],
        ];
        $errors = collect($this->import($rows)->assertStatus(422)->json('errors'))->keyBy('row');

        $this->assertSame(["Employee ID {$taken} is already used in another company."], $errors[2]['messages']);
        $this->assertSame(0, User::withoutGlobalScopes()->where('email', 'like', "%.{$this->tag}@phpunit.test")->count());
    }

    public function test_manual_mode_needs_an_id_on_every_row(): void
    {
        $this->setMode('manual');
        $rows = $this->rows(); // no Employee ID column at all
        $errors = $this->import($rows)->assertStatus(422)->json('errors');
        $this->assertEqualsCanonicalizing([2, 3], array_column($errors, 'row'));
        $this->assertStringContainsString('Employee ID is required', $errors[0]['messages'][0]);

        $rows[0][] = 'Emp Code'; // header alias
        $rows[1][] = 'ZQS-' . random_int(10000, 99999);
        $rows[2][] = 'ZQT-' . random_int(10000, 99999);
        $this->import($rows)->assertOk();
        $this->assertSame($rows[2][4], $this->idOf($rows[2][1]));
    }

    // ------------------------------------------------------------- .xlsx template (full-details import plan, phase 2)

    /** Downloads the template; returns [rows of the first sheet, workbook.xml, sheet1.xml, Lists sheet rows]. */
    private function template(): array
    {
        $res = $this->actingAs($this->admin)->get(route('employee.import.template'))->assertOk();
        $this->assertStringContainsString('employee_import_template.xlsx', (string) $res->headers->get('content-disposition'));
        $path = $res->baseResponse->getFile()->getPathname();

        try {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path) === true);
            $workbook = (string) $zip->getFromName('xl/workbook.xml');
            $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $reader = new \App\Support\Spreadsheet\SpreadsheetReader();
            $rows = $reader->readXlsx($path);
            $lists = $this->sheetRows($path, 'xl/worksheets/sheet3.xml');
        } finally {
            @unlink($path);
        }

        return [$rows, $workbook, $sheet1, $lists];
    }

    /** @return array<int,array<int,string>> inline-string cells of one worksheet part */
    private function sheetRows(string $path, string $part): array
    {
        $zip = new ZipArchive();
        $zip->open($path);
        $xml = simplexml_load_string((string) $zip->getFromName($part));
        $zip->close();
        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $cells[] = (string) $c->is->t;
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    public function test_template_is_xlsx_with_all_columns_and_the_employee_id_sample(): void
    {
        [$rows] = $this->template();
        $this->assertSame(array_values(\App\Services\User\EmployeeImportTemplate::COLUMNS), $rows[0]);
        $this->assertSame(['Employee ID', 'Name', 'Email', 'Mobile No', 'Password', 'Role', 'Date of Joining', 'Employment Type'], array_slice($rows[0], 0, 8));
        $sample = array_combine(array_keys(\App\Services\User\EmployeeImportTemplate::COLUMNS), $rows[1]);
        $this->assertSame('', $sample['employee_id']);
        $this->assertSame('Rahul Sharma', $sample['name']);
        $this->assertSame('Employee', $sample['role']);

        // sample country / state / city are real and belong together
        $state = \DB::table('states')->where('name', $sample['state'])->first();
        $this->assertNotNull($state);
        $this->assertSame((int) $state->country_code, (int) \DB::table('countries')->where('name', $sample['country'])->value('country_code'));
        $this->assertTrue(\DB::table('cities')->where('state_code', $state->state_code)->where('name', $sample['city'])->exists());

        $this->setMode('manual');
        [$rows] = $this->template();
        $this->assertSame('EMP-101', $rows[1][0]);
    }

    public function test_template_dropdowns_use_the_database_lists(): void
    {
        [, $workbook, $sheet1, $lists] = $this->template();

        $this->assertMatchesRegularExpression('/<sheet name="Lists" sheetId="3" state="hidden"/', $workbook);
        $this->assertStringContainsString('<sheet name="How to fill" sheetId="2" r:id', $workbook);
        $this->assertSame(10, substr_count($sheet1, '<dataValidation '));
        $this->assertStringContainsString('<formula1>&quot;Employee,Manager,HR&quot;</formula1>', $sheet1);
        $this->assertStringContainsString('<formula1>&quot;A+,A-,B+,B-,AB+,AB-,O+,O-&quot;</formula1>', $sheet1);
        $this->assertStringContainsString('INDIRECT(&quot;City_&quot;&amp;VLOOKUP(Y2,StateKeys,2,FALSE))', $sheet1);

        // every active language / state has its option, every active state its own city list
        $header = $lists[0];
        $column = fn (string $h) => array_values(array_filter(array_column(array_slice($lists, 1), array_search($h, $header, true)), fn ($v) => $v !== ''));
        $this->assertEqualsCanonicalizing(\DB::table('languages')->where('status', 1)->pluck('name')->map(fn ($n) => trim($n))->all(), $column('Languages'));
        foreach (\DB::table('states')->where('status', 1)->get() as $state) {
            $this->assertStringContainsString('<definedName name="City_'.$state->state_code.'">', $workbook);
            $this->assertEqualsCanonicalizing(
                \DB::table('cities')->where('status', 1)->where('state_code', $state->state_code)->pluck('name')->map(fn ($n) => trim($n))->all(),
                $column('City_'.$state->state_code),
                "cities of {$state->name}"
            );
        }
    }
}
