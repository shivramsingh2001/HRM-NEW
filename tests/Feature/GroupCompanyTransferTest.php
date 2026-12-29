<?php

namespace Tests\Feature;

use App\Models\EmployeeCompanyTransfer;
use App\Models\Leave;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\ApproverScope;
use App\Services\AuditLogger;
use App\Services\Company\CompanyAccess;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\GroupCompanies;
use App\Services\Company\GroupCompanyException;
use App\Services\FeatureService;
use App\Services\Payroll\PayslipCompany;
use App\Services\User\EmployeeListQuery;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Group Companies phase 5: transfers with history, first hire date, HR limited to some companies. Shared dev DB, everything rolled back. */
class GroupCompanyTransferTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private User $hr;

    private User $inside;

    private User $outside;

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
        $this->admin = User::where('role', 'admin')->where('status', 1)->firstOrFail();
        [$this->inside, $this->outside, $this->hr] = User::where('role', 'employee')->where('status', 1)->whereIn('id', UserJobDetail::query()->select('user_id'))->orderBy('id')->take(3)->get()->all();
        DB::table('users')->where('id', $this->hr->id)->update(['role' => 'hr', 'role_id' => DB::table('roles')->where('tenant_id', $tenantId)->where('slug', 'hr')->value('id')]);
        DB::table('user_reporting_heads')->where('reporting_head_id', $this->hr->id)->delete();
        $this->main = (int) app(GroupCompanies::class)->main($this->tenant)->id;
        $this->other = (int) app(GroupCompanies::class)->create($this->tenant, ['name' => 'PHPUnit Group Co', 'state' => 'Maharashtra'], null, 1)->id;
        DB::table('user_job_details')->where('tenant_id', $tenantId)->update(['company_id' => null]);
        DB::table('user_job_details')->where('user_id', $this->inside->id)->update(['company_id' => $this->other]);
        DB::table('user_job_details')->whereIn('user_id', [$this->inside->id, $this->outside->id])->update(['joining_date' => '2024-01-01']);
        DB::table('users')->where('id', $this->inside->id)->update(['name' => 'Insideperson Zz']);
        DB::table('users')->where('id', $this->outside->id)->update(['name' => 'Outsideperson Zz']);
        $this->as($this->admin);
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
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenant->id, 'feature_key' => 'group_companies'],
            ['is_enabled' => $on, 'overridden_by' => DB::table('super_admins')->value('id')]);
        app(FeatureService::class)->bust((int) $this->tenant->id);
    }

    private function as(User $user): void
    {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        $this->actingAs(User::findOrFail($user->id))->withSession(['tenant_id' => $this->tenant->id]);
    }

    /** The HR user, limited to the second company. */
    private function asLimitedHr(): void
    {
        DB::table('hr_company_access')->insert(['tenant_id' => $this->tenant->id, 'user_id' => $this->hr->id, 'company_id' => $this->other]);
        $this->as($this->hr);
    }

    private function stored(User $user): int
    {
        return (int) DB::table('user_job_details')->where('user_id', $user->id)->value('company_id');
    }

    private function leave(User $user): Leave
    {
        $id = DB::table('leaves')->insertGetId(['tenant_id' => $this->tenant->id, 'user_id' => $user->id, 'leave_type' => DB::table('leave_types')->where('tenant_id', $this->tenant->id)->value('id'),
            'start_date' => '2031-03-03', 'end_date' => '2031-03-03', 'total_days' => 1, 'status' => 'pending', 'reason' => 'phpunit', 'created_at' => now(), 'updated_at' => now()]);

        return Leave::withoutGlobalScopes()->findOrFail($id);
    }

    // ------------------------------------------------------------ transfers

    public function test_a_transfer_keeps_date_reason_and_history(): void
    {
        $this->postJson(route('employee.bulk-update'), ['action' => 'company', 'value' => $this->other, 'user_ids' => [$this->outside->id],
            'transfer_date' => today()->subDays(3)->toDateString(), 'transfer_reason' => 'New contract'])->assertOk()->assertJsonCount(1, 'data.updated');
        $this->assertSame($this->other, $this->stored($this->outside));
        $row = EmployeeCompanyTransfer::where('user_id', $this->outside->id)->sole();
        $this->assertSame([$this->main, $this->other, today()->subDays(3)->toDateString(), 'New contract', (int) $this->admin->id],
            [$row->from_company_id, $row->to_company_id, $row->effective_date->toDateString(), $row->reason, (int) $row->created_by]);

        $id = encrypt($this->outside->id);
        $this->get(route('employee.profile.tab', [$id, 'overview']))->assertOk()->assertSee('Company history')->assertSee('New contract');
        $this->get(route('employee.profile.form', ['id' => $id, 'form' => 'transfer-undo', 'transfer' => $row->id]))->assertOk()->assertSee('Undo transfer');
        $this->get(route('employee.profile.form', [$id, 'job']))->assertOk()->assertSee('name="transfer_date"', false)->assertSee('name="first_hire_date"', false);

        $this->postJson(route('group-company.undo-transfer', [$this->outside->id, $row->id]))->assertOk();
        $this->assertSame($this->main, $this->stored($this->outside));
        $this->assertSame(0, EmployeeCompanyTransfer::where('user_id', $this->outside->id)->count());
        $this->postJson(route('group-company.undo-transfer', [$this->outside->id, $row->id]))->assertStatus(422);
    }

    public function test_wrong_dates_are_refused(): void
    {
        $service = app(CompanyTransfers::class);
        $this->postJson(route('employee.bulk-update'), ['action' => 'company', 'value' => $this->other, 'user_ids' => [$this->outside->id],
            'transfer_date' => today()->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('transfer_date');
        $this->assertStringContainsString('joining date', (string) $service->problem($this->outside, $this->other, '2023-12-31'));
        $this->assertTrue($service->move($this->outside, $this->other, '2025-05-10'));
        $this->assertFalse($service->move($this->outside, $this->other, '2025-05-11'), 'already there');
        $this->expectException(GroupCompanyException::class);
        $service->move($this->outside, $this->main, '2025-05-09'); // before the last transfer
    }

    public function test_the_edit_form_saves_the_transfer_and_the_first_hire_date(): void
    {
        $form = ['step' => 3, 'employment_type' => 'full-time', 'type' => 'field', 'joining_date' => '2024-01-01'];
        $url = route('employee.update.step', encrypt($this->outside->id));
        $this->postJson($url, $form + ['group_company' => $this->main, 'first_hire_date' => '2020-04-01'])->assertOk();
        $this->assertSame(0, EmployeeCompanyTransfer::where('user_id', $this->outside->id)->count(), 'same company is no transfer');
        $this->assertSame('2020-04-01', substr((string) DB::table('user_job_details')->where('user_id', $this->outside->id)->value('first_hire_date'), 0, 10));

        $this->postJson($url, $form + ['group_company' => $this->other, 'transfer_date' => '2024-06-01', 'transfer_reason' => 'Moved'])->assertOk();
        $this->assertSame($this->other, $this->stored($this->outside));
        $this->assertSame('2024-06-01', EmployeeCompanyTransfer::where('user_id', $this->outside->id)->sole()->effective_date->toDateString());
        $this->assertSame(1, DB::table('user_job_details')->where('user_id', $this->outside->id)->count());
        $this->assertNotNull(DB::table('user_job_details')->where('user_id', $this->outside->id)->value('first_hire_date'), 'not sent = not touched');

        $this->postJson($url, $form + ['first_hire_date' => '2024-02-01'])->assertStatus(422); // after joining
        $this->postJson($url, $form + ['group_company' => $this->main, 'transfer_date' => '2024-05-01'])->assertStatus(422); // before the last one
        $this->assertSame($this->other, $this->stored($this->outside));
    }

    public function test_an_employee_without_job_details_gets_one_row(): void
    {
        DB::table('user_job_details')->where('user_id', $this->outside->id)->delete();
        $this->postJson(route('employee.update.step', encrypt($this->outside->id)), ['step' => 3, 'type' => 'field', 'group_company' => $this->other])->assertOk();
        $this->assertSame(1, DB::table('user_job_details')->where('user_id', $this->outside->id)->count());
        $this->assertSame($this->other, $this->stored($this->outside));
    }

    public function test_a_payslip_belongs_to_the_company_at_the_end_of_its_month(): void
    {
        $transfers = app(CompanyTransfers::class);
        $transfers->move($this->outside, $this->other, '2025-03-15');
        $transfers->move($this->outside, $this->main, '2025-06-01');
        $company = fn (string $month) => app(PayslipCompany::class)->columnsFor((int) $this->outside->id, (int) $this->tenant->id, $month)['company_id'];
        $this->assertSame([$this->main, $this->other, $this->other, $this->main], array_map($company, ['2025-02', '2025-03', '2025-05', '2025-06']));
        $this->assertSame('Maharashtra', app(PayslipCompany::class)->stateFor((int) $this->outside->id, (int) $this->tenant->id, '2025-04'));

        $people = User::whereIn('id', [$this->outside->id, $this->inside->id])->get();
        $this->assertEqualsCanonicalizing([$this->outside->id, $this->inside->id], $transfers->inCompanyOn($people, $this->other, '2025-04-30')->pluck('id')->all());
        $this->assertSame([$this->inside->id], $transfers->inCompanyOn($people, $this->other, '2025-06-30')->pluck('id')->all());
    }

    // ------------------------------------------------------------ HR access

    public function test_the_admin_chooses_the_companies_of_an_hr_user(): void
    {
        $this->get(route('group-company.index'))->assertOk()->assertSee('HR Access')->assertSee('name="access['.$this->hr->id.'][]"', false);
        $save = fn (array $companies) => $this->postJson(route('group-company.access'), ['users' => [$this->hr->id], 'access' => [$this->hr->id => $companies]]);
        $save([$this->other])->assertOk();
        $this->assertSame([$this->other], app(CompanyAccess::class)->companyIds(User::find($this->hr->id)));
        $save([999999999])->assertStatus(422);
        $this->postJson(route('group-company.access'), ['users' => [$this->outside->id]])->assertStatus(422); // not HR
        $save([])->assertOk();
        $this->assertNull(app(CompanyAccess::class)->companyIds(User::find($this->hr->id)));

        $this->as($this->hr);
        $this->postJson(route('group-company.access'), ['users' => [$this->hr->id]])->assertForbidden();
    }

    public function test_a_limited_hr_user_sees_only_their_people(): void
    {
        [$mine, $foreign] = [$this->leave($this->inside), $this->leave($this->outside)];
        $this->asLimitedHr();

        $this->assertEqualsCanonicalizing([$this->inside->id, $this->hr->id], app(EmployeeListQuery::class)->build([])->pluck('users.id')->all());
        $this->assertNotNull(Leave::find($mine->id));
        $this->assertNull(Leave::find($foreign->id));
        $this->assertSame([$this->inside->id], app(ApproverScope::class)->constrain(Leave::withoutGlobalScopes()->whereIn('id', [$mine->id, $foreign->id]), 'leaves.user_id', auth()->user(), 'leave')->pluck('user_id')->all());

        $this->get(route('employee.index'))->assertOk()->assertSee($this->inside->email)->assertDontSee($this->outside->email.'</');
        $this->get(route('employee.show', encrypt($this->inside->id)))->assertOk();
        $this->get(route('employee.show', encrypt($this->outside->id)))->assertForbidden();
        $this->get(route('employee.profile.tab', [encrypt($this->outside->id), 'overview']))->assertForbidden();
        $this->get(route('group-company.index'))->assertOk()->assertDontSee('HR Access')->assertDontSee(route('group-company.show', $this->main));
        $this->get(route('group-company.show', $this->main))->assertNotFound();
    }

    /** Pages that read with DB::table(), so no model scope helps them. */
    public function test_raw_queries_of_a_limited_hr_user_are_limited_too(): void
    {
        $this->asLimitedHr();
        foreach (['report.attendance.day.index', 'report.attendance.detail.index', 'report.attendance.detailed.index', 'shift.rotations.index', 'overtime.view-all'] as $name) {
            $this->get(route($name))->assertOk()->assertDontSee('Outsideperson Zz');
        }
        $this->withoutMiddleware(\App\Http\Middleware\CheckSingleDeviceLogin::class);
        $json = $this->actingAs(User::findOrFail($this->hr->id), 'api')->getJson('/api/ai/attendance?start_date='.today()->subDay()->toDateString().'&end_date='.today()->toDateString())->assertOk()->getContent();
        $this->assertStringContainsString('Insideperson Zz', $json);
        $this->assertStringNotContainsString('Outsideperson Zz', $json);
    }

    public function test_a_limited_hr_user_cannot_change_others_or_shared_settings(): void
    {
        $foreign = $this->leave($this->outside);
        $this->asLimitedHr();

        $this->postJson(route('employee.bulk-update'), ['action' => 'employment_type', 'value' => 'contract', 'user_ids' => [$this->outside->id]])->assertForbidden();
        $this->postJson(route('employee.toggle-status'), ['id' => $this->outside->id, 'status' => 0])->assertForbidden();
        $this->postJson(route('employee.bulk-update'), ['action' => 'company', 'value' => $this->main, 'user_ids' => [$this->inside->id]])->assertStatus(422); // no access to that company
        $this->putJson(route('request-limits-settings.update'), [])->assertForbidden();
        $this->assertSame(1, (int) DB::table('users')->where('id', $this->outside->id)->value('status'));
        try {
            $foreign->status = 'approved';
            $foreign->save();
            $this->fail('Saving a record of another company must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame('pending', DB::table('leaves')->where('id', $foreign->id)->value('status'));
    }

    public function test_reportees_unlimited_hr_admins_and_feature_off_are_not_limited(): void
    {
        DB::table('user_reporting_heads')->insert(['tenant_id' => $this->tenant->id, 'user_id' => $this->outside->id, 'reporting_head_id' => $this->hr->id, 'is_primary' => 0]);
        $everyone = User::count();
        $this->assertSame($everyone, User::mine()->count(), 'admin');
        $this->as($this->hr);
        $this->assertSame($everyone, User::mine()->count(), 'HR without chosen companies');
        $this->asLimitedHr();
        $this->assertEqualsCanonicalizing([$this->inside->id, $this->outside->id, $this->hr->id], User::mine()->pluck('id')->all(), 'own reportee of another company');
        $this->assertTrue(app(CompanyAccess::class)->allows((int) $this->outside->id));
        $this->feature(false);
        $this->as($this->hr);
        $this->assertSame($everyone, User::mine()->count(), 'feature off');
    }

    public function test_access_to_the_main_company_includes_people_without_a_stored_one(): void
    {
        DB::table('hr_company_access')->insert(['tenant_id' => $this->tenant->id, 'user_id' => $this->hr->id, 'company_id' => $this->main]);
        DB::table('user_job_details')->where('user_id', $this->outside->id)->delete();
        $everyone = User::count();
        $this->as($this->hr);
        $this->assertSame($everyone - 1, User::mine()->count());
        $this->assertNotContains($this->inside->id, User::mine()->pluck('id')->all());
        $this->assertTrue(app(CompanyAccess::class)->allows((int) $this->outside->id));
        $this->assertFalse(app(CompanyAccess::class)->allows((int) $this->inside->id));
    }

    public function test_hr_of_another_company_is_not_notified(): void
    {
        DB::table('hr_company_access')->insert(['tenant_id' => $this->tenant->id, 'user_id' => $this->hr->id, 'company_id' => $this->other]);
        app(CompanyAccess::class)->forget();
        $people = User::whereIn('id', [$this->hr->id, $this->admin->id])->get();
        $this->assertSame([$this->admin->id], app(CompanyAccess::class)->onlyConcerned($people, (int) $this->outside->id)->pluck('id')->all());
        $this->assertCount(2, app(CompanyAccess::class)->onlyConcerned($people, (int) $this->inside->id));
    }
}
