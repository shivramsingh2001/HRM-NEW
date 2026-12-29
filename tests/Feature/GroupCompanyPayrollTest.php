<?php

namespace Tests\Feature;

use App\Models\MonthlyPayroll;
use App\Models\PayrollComponentMaster;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Company\GroupCompanies;
use App\Services\FeatureService;
use App\Services\Payroll\MonthlyPayrollCardsService;
use App\Services\Payroll\PayrollCalculationEngine;
use App\Services\Payroll\PayrollRunException;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayslipContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Group Companies phase 3: payroll and payslips per company. Shared dev DB, everything rolled back. */
class GroupCompanyPayrollTest extends TestCase
{
    private Tenant $tenant;

    /** @var list<User> */
    private array $people;

    private string $month;

    private int $main;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $tenantId = (int) DB::table('payroll_employee_structures as s')->join('users', 'users.id', '=', 's.user_id')
            ->join('user_job_details as j', 'j.user_id', '=', 'users.id')->join('tenants as t', 't.id', '=', 's.tenant_id')
            ->where('s.is_current', 1)->whereNull('s.deleted_at')->where('users.status', 1)->where('t.payroll_dynamic_ui_enabled', 1)
            ->groupBy('s.tenant_id')->havingRaw('COUNT(DISTINCT users.id) >= 2')->orderBy('s.tenant_id')->value('s.tenant_id');
        if (! $tenantId) {
            $this->markTestSkipped('Needs a company with two people on the dynamic payroll engine.');
        }
        $this->tenant = Tenant::findOrFail($tenantId);
        app()->instance('current_tenant', $this->tenant);
        DB::beginTransaction();
        $this->feature(true);
        $this->actingAs(User::where('role', 'admin')->where('status', 1)->firstOrFail())->withSession(['tenant_id' => $tenantId]);
        $this->month = now()->addMonthsNoOverflow(4)->format('Y-m'); // no payslips, no lock
        $this->people = User::where('status', 1)->whereHas('currentDynamicPayrollStructure')->whereHas('jobDetails')->orderBy('id')->take(2)->get()->all();
        $this->main = (int) app(GroupCompanies::class)->main($this->tenant)->id;
        $this->other = (int) app(GroupCompanies::class)->create($this->tenant, [
            'name' => 'PHPUnit Group Co', 'legal_name' => 'PHPUnit Group Co Pvt Ltd', 'address' => '12 Test Road', 'city' => 'Pune',
            'state' => 'Maharashtra', 'pincode' => '411001', 'gstnumber' => '27ABCDE1234F1Z5', 'pf_number' => 'MHPUN0012345',
        ], null, 1)->id;
        $this->move($this->people[0], $this->other);
        $this->move($this->people[1], null);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if (isset($this->tenant)) {
            app(FeatureService::class)->bust((int) $this->tenant->id);
        }
        parent::tearDown();
    }

    private function feature(bool $on): void
    {
        $by = DB::table('super_admins')->value('id');
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenant->id, 'feature_key' => 'group_companies'], ['is_enabled' => $on, 'overridden_by' => $by]);
        app(FeatureService::class)->bust((int) $this->tenant->id);
    }

    private function move(User $user, ?int $company): void
    {
        DB::table('user_job_details')->where('user_id', $user->id)->update(['company_id' => $company]);
    }

    private function slip(User $user): MonthlyPayroll
    {
        return app(PayrollRunService::class)->processDynamic($user, (int) $this->tenant->id, $this->month, null, false)->refresh();
    }

    private function pdfHtml(MonthlyPayroll $slip): string
    {
        return view('client.payroll.monthly-payroll.pdf', [
            'monthlyPayroll' => $slip->load(['user', 'components', 'payrollMaster']), 'bankDetails' => null,
            'company' => app(PayslipContext::class)->company((int) $this->tenant->id, $slip),
        ])->render();
    }

    /** Gives the person a Professional Tax component and both states a slab. */
    private function professionalTax(User $user): void
    {
        $master = PayrollComponentMaster::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('statutory_type', 'pt')->firstOrFail();
        DB::table($master->getTable())->where('id', $master->id)->update(['is_active' => 1, 'is_statutory' => 1]);
        $structure = $user->currentDynamicPayrollStructure()->firstOrFail();
        DB::table('payroll_employee_components')->updateOrInsert(
            ['payroll_employee_structure_id' => $structure->id, 'payroll_component_master_id' => $master->id],
            ['tenant_id' => $this->tenant->id, 'calculation_method' => 'fixed_amount', 'calculation_base_type' => 'none', 'amount' => 5, 'is_enabled' => 1]
        );
        DB::table('tenants')->where('id', $this->tenant->id)->update(['state' => 'Karnataka']);
        $this->tenant->state = 'Karnataka';
        DB::table('statutory_pt_slabs')->where('tenant_id', $this->tenant->id)->delete();
        foreach (['Karnataka' => 111, 'Maharashtra' => 222] as $state => $tax) {
            DB::table('statutory_pt_slabs')->insert(['tenant_id' => $this->tenant->id, 'state_code' => $state, 'effective_from' => '2020-01-01',
                'gross_salary_min' => 0, 'pt_amount' => $tax, 'gender' => 'all']);
        }
    }

    private function tax(User $user, ?string $month = null): float
    {
        $lines = app(PayrollCalculationEngine::class)->calculate($user, (int) $this->tenant->id, $month ?? $this->month, false)['line_items'];

        return (float) (collect($lines)->firstWhere('code', 'pt')['amount'] ?? -1);
    }

    public function test_salaries_are_the_same_with_the_feature_off_and_on(): void
    {
        $amounts = function (User $user): array {
            $slip = $this->slip($user);
            $lines = $slip->components()->orderBy('id')->get(['component_name', 'component_type', 'amount'])->toArray();
            $row = Arr::except($slip->getAttributes(), ['id', 'created_at', 'updated_at', 'company_id', 'company_details']);
            $company = $slip->company_id;
            $slip->components()->delete();
            $slip->delete();

            return [$row, $lines, $company];
        };
        // A month that was really worked, so the amounts are not zero.
        $paid = MonthlyPayroll::where('engine_version', 'dynamic_v1')->where('net_payable', '>', 0)->whereHas('user.currentDynamicPayrollStructure')->latest('id')->first();
        if (! $paid) {
            $this->markTestSkipped('Needs a dynamic payslip with an amount.');
        }
        $this->month = $paid->payroll_month;
        $user = $paid->user;
        $this->move($user, null);
        MonthlyPayroll::where('user_id', $user->id)->where('payroll_month', $this->month)->delete();
        $this->feature(false);
        [$row, $lines, $company] = $amounts($user);
        $this->assertGreaterThan(0, (float) $row['gross_earnings']);
        $this->assertNull($company, 'feature off stores nothing');
        $this->feature(true);
        [$rowOn, $linesOn, $companyOn] = $amounts($user);
        $this->assertSame($this->main, $companyOn);
        $this->assertSame($row, $rowOn);
        $this->assertSame($lines, $linesOn);
    }

    public function test_a_payslip_keeps_its_company_after_a_transfer_and_an_edit(): void
    {
        $slip = $this->slip($this->people[0]);
        $this->assertSame($this->other, $slip->company_id);
        $before = $this->pdfHtml($slip);
        $this->assertStringContainsString('PHPUnit Group Co Pvt Ltd', $before);
        $this->assertStringContainsString('12 Test Road, Pune, Maharashtra - 411001', $before);
        $this->assertStringContainsString('PF No: MHPUN0012345', $before);
        $this->assertStringNotContainsString('shurt_logo', $before);

        $this->move($this->people[0], null);
        DB::table('companies')->where('id', $this->other)->update(['legal_name' => 'Renamed Ltd', 'address' => 'Elsewhere']);
        $this->assertSame($before, $this->pdfHtml($slip->fresh()));
        $this->feature(false);
        $this->assertSame($before, $this->pdfHtml($slip->fresh()), 'also after the feature is switched off');
    }

    public function test_main_company_and_old_payslips_print_the_tenant(): void
    {
        $slip = $this->slip($this->people[1]);
        $tenant = DB::table('tenants')->where('id', $this->tenant->id)->first();
        $printed = app(PayslipContext::class)->company((int) $this->tenant->id, $slip);
        $this->assertSame([$tenant->company_name, $tenant->logo], [$printed->company_name, $printed->logo]);
        $this->assertSame(trim((string) $tenant->address), (string) $printed->address);

        $slip->forceFill(['company_id' => null, 'company_details' => null])->save();
        $this->assertEquals($tenant, app(PayslipContext::class)->company((int) $this->tenant->id, $slip->fresh()));
    }

    public function test_professional_tax_follows_the_company_and_stays_on_a_made_payslip(): void
    {
        [$inOther, $inMain] = $this->people;
        $this->professionalTax($inOther);
        $this->professionalTax($inMain);
        $this->assertSame(222.0, $this->tax($inOther));
        $this->assertSame(111.0, $this->tax($inMain));

        $slip = $this->slip($inOther);
        $this->assertSame(222.0, (float) $slip->professional_tax);
        $this->move($inOther, null);
        $this->assertSame(222.0, $this->tax($inOther), 'the payslip of that month decides');
        $this->assertSame(111.0, $this->tax($inOther, now()->addMonthsNoOverflow(5)->format('Y-m')), 'the next month is the new company');

        $this->feature(false);
        $this->move($inMain, $this->other);
        $this->assertSame(111.0, $this->tax($inMain), 'feature off = the tenant');
    }

    public function test_payroll_runs_for_one_company_only(): void
    {
        $form = ['payroll_month' => $this->month, 'employee_selection' => 'all', 'company' => $this->other];
        $this->get(route('monthly-payrolls.create'))->assertOk()->assertSee('id="payroll_company"', false)->assertSee('PHPUnit Group Co');
        $this->post(route('monthly-payrolls.store'), $form)->assertRedirect()->assertSessionHas('success');
        $made = MonthlyPayroll::where('payroll_month', $this->month)->get();
        $this->assertSame([(int) $this->people[0]->id], $made->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        $foreign = (int) DB::table('companies')->where('tenant_id', '!=', $this->tenant->id)->value('id');
        $this->post(route('monthly-payrolls.store'), ['company' => $foreign] + $form)->assertSessionHasErrors('company');

        // Someone ticked from another company is not paid with this one.
        $this->expectException(PayrollRunException::class);
        app(PayrollRunService::class)->run((int) $this->tenant->id, $this->month, 'selected', [$this->people[1]->id], false, false, false, $this->other);
    }

    public function test_list_filter_cards_and_csv(): void
    {
        $mine = $this->slip($this->people[0]);
        $old = $this->slip($this->people[1]);
        $old->forceFill(['company_id' => null, 'company_details' => null])->save(); // made before the feature
        $ids = fn (array $query) => $this->get(route('monthly-payrolls.index', ['month' => $this->month] + $query))->assertOk()
            ->viewData('monthlyPayrolls')->pluck('id')->sort()->values()->all();
        $this->assertSame([$mine->id, $old->id], $ids([]));
        $this->assertSame([$mine->id], $ids(['company' => $this->other]));
        $this->assertSame([$old->id], $ids(['company' => $this->main]));
        $this->assertSame([], $ids(['company' => 999999999]));
        $this->assertSame(1, app(MonthlyPayrollCardsService::class)->forList($this->month, null, null, companyId: $this->other)['employees']);

        $csv = fn () => $this->post(route('monthly-payrolls.export'), ['ids' => json_encode([$mine->id, $old->id])])->assertOk()->getContent();
        $this->assertStringContainsString('"Employee Name",Company,Month', $csv());
        $this->assertStringContainsString('PHPUnit Group Co', $csv());
        $this->get(route('monthly-payrolls.show', $mine->id))->assertOk()->assertSee('PHPUnit Group Co');
        $this->assertArrayNotHasKey('company_details', $mine->toArray());

        $this->feature(false);
        $this->assertStringContainsString('"Employee Name",Month', $csv());
        $this->assertSame([$mine->id, $old->id], $ids(['company' => $this->other]));
        $this->get(route('monthly-payrolls.index'))->assertOk()->assertDontSee('All Companies');
        $this->get(route('monthly-payrolls.create'))->assertOk()->assertDontSee('id="payroll_company"', false);
    }

    public function test_compliance_page_names_the_states_without_slabs(): void
    {
        DB::table('statutory_pt_slabs')->where('tenant_id', $this->tenant->id)->delete();
        $this->get(route('payroll-compliance.index'))->assertOk()->assertSee('Maharashtra (PHPUnit Group Co)');
        $this->feature(false);
        $this->get(route('payroll-compliance.index'))->assertOk()->assertDontSee('No slabs yet for');
    }
}
