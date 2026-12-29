<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\AuditLogger;
use App\Services\Company\EmployeeCompany;
use App\Services\Company\GroupCompanies;
use App\Services\FeatureService;
use App\Services\User\EmployeeExport;
use App\Services\User\EmployeeImportService;
use App\Services\User\EmployeeImportTemplate;
use App\Services\User\EmployeeListQuery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Group Companies phase 2: the company of an employee. Shared dev DB, everything rolled back. */
class GroupCompanyEmployeesTest extends TestCase
{
    private Tenant $tenant;

    private User $person;

    private User $second;

    private int $main;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 5')->orderBy('tenant_id')->value('tenant_id');
        $this->tenant = Tenant::findOrFail($tenantId);
        app()->instance('current_tenant', $this->tenant);
        DB::beginTransaction();
        $this->spy(AuditLogger::class);
        $this->feature(true);
        $this->actingAs(User::where('role', 'admin')->where('status', 1)->firstOrFail())->withSession(['tenant_id' => $tenantId]);
        [$this->person, $this->second] = User::where('role', 'employee')->where('status', 1)->whereIn('id', UserJobDetail::query()->select('user_id'))->orderBy('id')->take(2)->get()->all();
        $this->main = (int) app(GroupCompanies::class)->main($this->tenant)->id;
        $this->other = (int) app(GroupCompanies::class)->create($this->tenant, ['name' => 'PHPUnit Group Co', 'state' => 'Maharashtra'], null, 1)->id;
        $this->store($this->person, null);
        $this->store($this->second, $this->main);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        app(FeatureService::class)->bust((int) $this->tenant->id);
        parent::tearDown();
    }

    private function feature(bool $on): void
    {
        $by = DB::table('super_admins')->value('id');
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenant->id, 'feature_key' => 'group_companies'], ['is_enabled' => $on, 'overridden_by' => $by]);
        app(FeatureService::class)->bust((int) $this->tenant->id);
    }

    private function store(User $user, ?int $company): void
    {
        DB::table('user_job_details')->where('user_id', $user->id)->update(['company_id' => $company]);
    }

    private function stored(User $user): ?int
    {
        $id = DB::table('user_job_details')->where('user_id', $user->id)->value('company_id');

        return $id === null ? null : (int) $id;
    }

    private function bulk(int $company, User ...$users): TestResponse
    {
        return $this->postJson(route('employee.bulk-update'), ['action' => 'company', 'value' => $company, 'user_ids' => array_map(fn (User $u) => $u->id, $users)]);
    }

    /** @return list<int> */
    private function listed(int $company): array
    {
        return app(EmployeeListQuery::class)->build(['company' => $company])->pluck('users.id')->map(fn ($id) => (int) $id)->all();
    }

    private function role(string $role): void
    {
        $id = (int) auth()->id();
        DB::table('users')->where('id', $id)->update(['role' => $role]);
        app('auth')->forgetGuards();
        $this->actingAs(User::findOrFail($id))->withSession(['tenant_id' => $this->tenant->id]);
    }

    public function test_bulk_change_moves_only_who_is_somewhere_else(): void
    {
        $this->bulk($this->main, $this->person, $this->second)->assertOk()->assertJsonCount(2, 'data.unchanged');
        $this->assertNull($this->stored($this->person), 'empty already means the main company');

        $this->bulk($this->other, $this->person, $this->second)->assertOk()->assertJsonCount(2, 'data.updated');
        $this->assertSame([$this->other, $this->other], [$this->stored($this->person), $this->stored($this->second)]);
        $this->postJson(route('employee.bulk-values'), ['action' => 'company', 'user_ids' => [$this->person->id]])->assertOk()->assertJsonPath('employees.0.current', 'PHPUnit Group Co');
    }

    public function test_a_foreign_inactive_or_unknown_company_is_refused(): void
    {
        $foreign = (int) DB::table('companies')->where('tenant_id', '!=', $this->tenant->id)->value('id');
        $this->bulk($foreign, $this->person)->assertStatus(422);
        $this->bulk(999999999, $this->person)->assertStatus(422);
        DB::table('companies')->where('id', $this->other)->update(['status' => 0]);
        $this->bulk($this->other, $this->person)->assertStatus(422);
        $this->assertNull($this->stored($this->person));
    }

    public function test_the_list_filter_counts_everyone_exactly_once(): void
    {
        $all = app(EmployeeListQuery::class)->build([])->count();
        $this->store($this->second, $this->other);
        $this->assertSame([(int) $this->second->id], $this->listed($this->other));
        $this->assertContains((int) $this->person->id, $this->listed($this->main));
        $this->assertSame($all - 1, count($this->listed($this->main)));
        DB::table('user_job_details')->where('user_id', $this->person->id)->delete(); // no job details at all = main company
        $this->assertContains((int) $this->person->id, $this->listed($this->main));
        $this->assertSame([], $this->listed(999999999));

        $this->get(route('employee.index', ['company' => $this->other]))->assertOk()->assertSee('All Companies')->assertSee($this->second->email)
            ->assertSee('<th>Company</th>', false)->assertSee('data-bulk-edit="company"', false)->assertSee('<select name="group_company"', false);
        $this->getJson(route('employee.bulk-ids', ['company' => $this->other]))->assertOk()->assertJson(['ids' => [$this->second->id], 'count' => 1]);
    }

    public function test_company_page_add_and_remove(): void
    {
        $this->get(route('group-company.show', $this->other))->assertOk()->assertSee('No members in this company')->assertSee('data-note="Now in: '.e($this->tenant->company_name), false);
        $this->bulk($this->other, $this->person)->assertOk();
        $this->get(route('group-company.show', $this->other))->assertOk()->assertSee('data-user="'.$this->person->id.'"', false);

        $main = $this->get(route('group-company.show', $this->main))->assertOk()->assertSee('data-note="Now in: PHPUnit Group Co"', false);
        $main->assertDontSee('data-user="', false); // nobody can be removed from the main company

        $remove = fn (int $company) => $this->postJson(route('employee.remove-from-group'), ['field' => 'company', 'group_id' => $company, 'user_id' => $this->person->id]);
        $remove($this->other)->assertOk()->assertJson(['message' => 'Employee moved back to '.$this->tenant->company_name.'.']);
        $this->assertSame($this->main, $this->stored($this->person));
        $remove($this->other)->assertStatus(422);
        $remove($this->main)->assertStatus(422);

        $foreign = (int) DB::table('companies')->where('tenant_id', '!=', $this->tenant->id)->value('id');
        $this->get(route('group-company.show', $foreign))->assertNotFound();
    }

    public function test_the_page_and_the_company_list_agree_on_the_number_of_people(): void
    {
        $this->store($this->second, $this->other);
        foreach (app(GroupCompanies::class)->list($this->tenant) as $company) {
            $members = app(\App\Services\User\OrgGroupMembers::class)->members('company', (int) $company->id);
            $this->assertCount((int) $company->getAttribute('employees_count'), $members, $company->name);
        }
    }

    public function test_employee_form_saves_the_company_and_leaves_it_alone_when_not_sent(): void
    {
        $save = fn (array $data) => $this->postJson(route('employee.update.step', encrypt($this->person->id)), $data + ['step' => 3, 'employment_type' => 'full-time']);
        $save(['group_company' => $this->other])->assertOk();
        $this->assertSame($this->other, $this->stored($this->person));
        $save([])->assertOk();
        $this->assertSame($this->other, $this->stored($this->person));
        $this->get(route('employee.profile.form', [encrypt($this->person->id), 'job']))->assertOk()->assertSee('<option value="'.$this->other.'" selected', false);
        $this->getJson(route('employee.load.data', ['employee_id' => $this->person->employee_id]))->assertOk()->assertJsonPath('data.job.group_company', $this->other);

        // The company became inactive: this employee may keep it, others cannot get it.
        DB::table('companies')->where('id', $this->other)->update(['status' => 0]);
        $save(['group_company' => $this->other])->assertOk();
        $this->assertSame($this->other, $this->stored($this->person));
        $this->postJson(route('employee.update.step', encrypt($this->second->id)), ['step' => 3, 'employment_type' => 'full-time', 'group_company' => $this->other]);
        $this->assertSame($this->main, $this->stored($this->second));

        $this->feature(false);
        $save(['group_company' => $this->main])->assertOk();
        $this->assertSame($this->other, $this->stored($this->person), 'feature off: the field is ignored');
    }

    public function test_a_new_employee_can_get_a_company_in_the_wizard(): void
    {
        DB::table('user_job_details')->where('user_id', $this->person->id)->delete();
        $this->postJson(route('employee.save.step'), ['step' => 3, 'employee_id' => $this->person->employee_id, 'employment_type' => 'full-time', 'type' => 'office',
            'leave_type_assigned' => [(string) \App\Models\LeaveType::value('id')], 'group_company' => $this->other])->assertOk();
        $this->assertSame($this->other, $this->stored($this->person));
        $this->assertSame([(int) \App\Models\LeaveType::value('id')], UserJobDetail::where('user_id', $this->person->id)->firstOrFail()->assignedLeaveTypeIds());
    }

    public function test_export_has_the_company_column_only_with_the_feature(): void
    {
        $this->store($this->second, $this->other);
        $rows = iterator_to_array(app(EmployeeExport::class)->rows([$this->person->id, $this->second->id], false), false);
        $at = array_search('Company', $rows[0], true);
        $this->assertSame([$this->tenant->company_name, 'PHPUnit Group Co'], [$rows[1][$at], $rows[2][$at]]);
        $this->assertContains('Company', iterator_to_array(app(EmployeeExport::class)->rows([$this->person->id], true), false)[0]);

        $this->feature(false);
        $this->assertNotContains('Company', iterator_to_array(app(EmployeeExport::class)->rows([$this->person->id], false), false)[0]);
    }

    public function test_import_reads_the_company_by_name(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['employee_id_mode' => 'auto']);
        $import = function (string ...$companies) {
            $csv = "Name,Email,Mobile No,Password,Company\n";
            foreach ($companies as $i => $company) {
                $csv .= "Import {$i},gc.import{$i}@example.test,91234500{$i}7,secret1,{$company}\n";
            }

            return app(EmployeeImportService::class)->import(UploadedFile::fake()->createWithContent('e.csv', $csv), (int) $this->tenant->id);
        };
        $wrong = $import('Unknown Ltd');
        $this->assertSame(0, $wrong['created']);
        $this->assertStringContainsString('Company must be one of: '.$this->tenant->company_name.', ', implode(' ', $wrong['errors'][0]['messages']));

        $this->assertSame(['created' => 3, 'errors' => []], $import('phpunit group co', '', $this->tenant->company_name));
        $companies = array_map(fn (int $i) => app(EmployeeCompany::class)->idOf(data_get(User::where('email', "gc.import{$i}@example.test")->firstOrFail(), 'jobDetails.company_id')), [0, 1, 2]);
        $this->assertSame([$this->other, $this->main, $this->main], $companies);
    }

    public function test_import_template_has_the_company_list_only_with_the_feature(): void
    {
        $header = function () {
            $path = app(EmployeeImportTemplate::class)->build((int) $this->tenant->id);
            $zip = new \ZipArchive();
            $zip->open($path);
            $workbook = (string) $zip->getFromName('xl/workbook.xml');
            $zip->close();
            $rows = app(\App\Support\Spreadsheet\SpreadsheetReader::class)->read(new UploadedFile($path, 't.xlsx', null, null, true));
            unlink($path);

            return [$rows, str_contains($workbook, '<definedName name="Companies">')];
        };
        [$rows, $list] = $header();
        $this->assertSame(['Role', 'Company', 'Date of Joining'], array_slice($rows[0], 5, 3));
        $this->assertSame($this->tenant->company_name, $rows[1][6]);
        $this->assertTrue($list);
        $this->feature(false);
        [$rows, $list] = $header();
        $this->assertSame(array_values(EmployeeImportTemplate::COLUMNS), $rows[0]);
        $this->assertFalse($list);
    }

    public function test_hr_may_change_it_a_manager_may_not_and_off_hides_everything(): void
    {
        $this->role('hr');
        $this->get(route('group-company.show', $this->other))->assertOk();
        $this->bulk($this->other, $this->person)->assertOk();
        $this->assertSame($this->other, $this->stored($this->person));
        $this->store($this->person, null);

        $this->feature(false);
        $this->bulk($this->other, $this->person)->assertStatus(422);
        $this->postJson(route('employee.remove-from-group'), ['field' => 'company', 'group_id' => $this->other, 'user_id' => $this->person->id])->assertForbidden();
        $this->getJson(route('group-company.show', $this->other))->assertForbidden();
        $this->get(route('employee.index', ['company' => $this->other]))->assertOk()->assertSee($this->person->email)
            ->assertDontSee('All Companies')->assertDontSee('<th>Company</th>', false)->assertDontSee('<select name="group_company"', false)->assertDontSee('data-bulk-edit="company"', false);

        $this->feature(true);
        $this->role('manager');
        $this->bulk($this->other, $this->person)->assertForbidden();
        $this->getJson(route('group-company.show', $this->other))->assertForbidden();
        $this->assertNull($this->stored($this->person));
    }
}
