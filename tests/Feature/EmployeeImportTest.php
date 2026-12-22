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
        \DB::table('audit_logs')->where('entity_type', 'users')->whereIn('entity_id', $ids)->delete();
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

    public function test_template_has_the_employee_id_column(): void
    {
        $get = fn () => $this->actingAs($this->admin)->get(route('employee.import.template'))->assertOk()->streamedContent();
        $auto = $get();
        $this->assertStringContainsString('"Employee ID",Name,Email,"Mobile No",Password', $auto);
        $this->assertStringContainsString("\n,\"Rahul Sharma\"", $auto);

        $this->setMode('manual');
        $this->assertStringContainsString("\nEMP-101,\"Rahul Sharma\"", $get());
    }
}
