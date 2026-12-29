<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Employee page → download (CSV list, full Excel). Shared dev DB, everything rolled back. */
class EmployeeExportTest extends TestCase
{
    private int $tenantId;

    private User $admin;

    private User $one;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 5')->orderBy('tenant_id')->value('tenant_id');
        app()->instance('current_tenant', Tenant::findOrFail($this->tenantId));
        DB::beginTransaction();
        $this->spy(AuditLogger::class);
        $this->admin = User::where('role', 'admin')->where('status', 1)->firstOrFail();
        $this->one = User::where('role', 'employee')->where('status', 1)->whereHas('jobDetails')->orderBy('id')->firstOrFail();
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    /** @param array<string, mixed> $data */
    private function export(array $data): TestResponse
    {
        return $this->post(route('employee.export'), $data);
    }

    /** @return list<array<string, string>> rows keyed by column */
    private function csv(TestResponse $response): array
    {
        $response->assertOk();
        $lines = array_map(fn ($line) => str_getcsv($line), explode("\n", trim(substr($response->streamedContent(), 3))));
        $header = array_shift($lines);

        return array_map(fn ($line) => array_combine($header, $line), $lines);
    }

    /** @return list<array<string, string>> */
    private function excel(TestResponse $response): array
    {
        $response->assertOk();
        $rows = app(SpreadsheetReader::class)->readXlsx($response->baseResponse->getFile()->getPathname());
        $header = array_shift($rows);

        return array_map(fn ($row) => array_combine($header, array_pad(array_map('strval', $row), count($header), '')), $rows);
    }

    private function addPeople(int $count): void
    {
        DB::table('users')->insert(array_map(fn ($i) => ['tenant_id' => $this->tenantId, 'name' => 'Zz Export '.$i, 'email' => "zz.export{$i}@example.test",
            'employee_id' => 'ZZEXP'.$i, 'role' => 'employee', 'status' => '1', 'password' => 'x'], range(1, $count)));
    }

    public function test_csv_has_every_matching_employee_under_the_right_columns(): void
    {
        $this->addPeople(60);
        $rows = $this->csv($this->export(['format' => 'list', 'search' => 'ZZEXP']));
        $this->assertCount(60, $rows, 'more than one page');
        $this->assertSame(range(1, 60), array_map(fn ($r) => (int) $r['Sr. No.'], $rows));
        $this->assertSame(['ZZEXP1', 'Zz Export 1', 'zz.export1@example.test', 'Employee', 'Active'],
            [$rows[0]['Employee ID'], $rows[0]['Name'], $rows[0]['Email'], $rows[0]['Role'], $rows[0]['Status']]);

        $all = $this->csv($this->export(['format' => 'list']));
        $this->assertCount(DB::table('users')->where('tenant_id', $this->tenantId)->where('role', '!=', 'admin')->count(), $all);
        $this->assertCount(0, array_filter($this->csv($this->export(['format' => 'list', 'status' => '0'])), fn ($r) => $r['Status'] !== 'Inactive'));
    }

    public function test_ticked_employees_only_and_never_another_company(): void
    {
        $other = (int) DB::table('users')->where('tenant_id', '!=', $this->tenantId)->where('role', 'employee')->value('id');
        $rows = $this->csv($this->export(['format' => 'list', 'search' => 'matches nobody', 'user_ids' => "{$this->one->id},{$other},{$this->admin->id}"]));
        $this->assertSame([$this->one->name], array_column($rows, 'Name'));
        $this->export(['format' => 'list', 'user_ids' => (string) $other])->assertRedirect()->assertSessionHasErrors('error');
        $this->export(['format' => 'list', 'user_ids' => '1;2'])->assertSessionHasErrors('user_ids');
    }

    public function test_a_name_cannot_run_as_a_formula(): void
    {
        DB::table('users')->where('id', $this->one->id)->update(['name' => '=1+1']);
        $this->assertSame("'=1+1", $this->csv($this->export(['format' => 'list', 'user_ids' => (string) $this->one->id]))[0]['Name']);
    }

    public function test_full_excel_and_private_numbers_only_when_asked(): void
    {
        $id = (int) $this->one->id;
        $head = User::where('id', '!=', $id)->where('role', 'employee')->firstOrFail();
        DB::table('user_job_details')->where('user_id', $id)->update(['joining_date' => '2024-01-10', 'type' => 'field', 'reporting_head' => $head->id, 'office_branch' => null]);
        DB::table('user_reporting_heads')->where('user_id', $id)->delete();
        DB::table('user_attendance_locations')->where('user_id', $id)->delete();
        DB::table('user_basic_details')->updateOrInsert(['user_id' => $id], ['tenant_id' => $this->tenantId, 'dob' => '1995-08-15', 'gender' => 'f', 'pan_no' => 'ABCDE1234F', 'deleted_at' => null]);
        DB::table('user_bank_details')->updateOrInsert(['user_id' => $id], ['tenant_id' => $this->tenantId, 'account_number' => '001234567890123456', 'ifsc' => 'HDFC0000001', 'deleted_at' => null]);

        $row = $this->excel($this->export(['format' => 'full', 'user_ids' => (string) $id]))[0];
        $this->assertSame([$this->one->name, 'Field', '10-01-2024', $head->name, 'All Locations', '15-08-1995', 'Female'],
            [$row['Name'], $row['Work Type'], $row['Joining Date'], $row['Reporting Head'], $row['Attendance Location'], $row['Date of Birth'], $row['Gender']]);
        $this->assertArrayNotHasKey('PAN No', $row);
        $this->assertArrayNotHasKey('Account Number', $row);

        $row = $this->excel($this->export(['format' => 'full', 'private' => 1, 'user_ids' => (string) $id]))[0];
        $this->assertSame(['ABCDE1234F', '001234567890123456', 'HDFC0000001'], [$row['PAN No'], $row['Account Number'], $row['IFSC']]);
        app(AuditLogger::class)->shouldHaveReceived('record')->withArgs(fn (...$a) => ($a[3] ?? null) === 'employee.exported' && $a[7]['bank_and_id_numbers'] === 'Yes')->once();
    }

    public function test_who_may_download(): void
    {
        foreach (['hr' => [200, 200], 'manager' => [200, 403], 'employee' => [403, 403]] as $role => [$list, $full]) {
            DB::table('users')->where('id', $this->one->id)->update(['role' => $role]);
            app('auth')->forgetGuards();
            $this->actingAs(User::find($this->one->id))->withSession(['tenant_id' => $this->tenantId]);
            $this->export(['format' => 'list'])->assertStatus($list);
            $this->export(['format' => 'full'])->assertStatus($full);
        }
    }

    public function test_page_offers_the_downloads(): void
    {
        $this->get(route('employee.index', ['search' => 'a']))->assertOk()->assertSee('id="employeeExportForm"', false)
            ->assertSee('name="search" value="a"', false)->assertSee('id="employeeExportModal"', false)->assertDontSee('exportToCSV', false);
    }

    public function test_attendance_type_filter_is_the_same_for_page_select_all_and_download(): void
    {
        $people = User::where('role', 'employee')->whereHas('jobDetails')->orderBy('id')->take(3)->pluck('id')->all();
        DB::table('user_job_details')->where('tenant_id', $this->tenantId)->update(['attendance_type' => 'manual_attendance']);
        DB::table('user_job_details')->whereIn('user_id', array_slice($people, 0, 2))->update(['attendance_type' => 'face_verification']);
        DB::table('user_job_details')->where('user_id', $people[2])->delete();
        $total = DB::table('users')->where('tenant_id', $this->tenantId)->where('role', '!=', 'admin')->count();

        foreach (['face_verification' => 2, 'manual_attendance' => $total - 2, 'biometric_only' => 0, '' => $total] as $type => $expected) {
            $this->assertSame($expected, $this->getJson(route('employee.bulk-ids', ['attendance_type' => $type]))->assertOk()->json('count'), "select all: {$type}");
            $page = $this->get(route('employee.index', ['attendance_type' => $type]))->assertOk();
            $this->assertSame($expected, $page->viewData('users')->total(), "page: {$type}");
        }
        $page = $this->get(route('employee.index', ['attendance_type' => 'face_verification']));
        $page->assertSee('<option value="face_verification" selected>', false)->assertSee('name="attendance_type" value="face_verification"', false);
        $rows = $this->csv($this->export(['format' => 'list', 'attendance_type' => 'face_verification']));
        $this->assertSame(['Face Verification', 'Face Verification'], array_column($rows, 'Attendance Type'));
    }
}
