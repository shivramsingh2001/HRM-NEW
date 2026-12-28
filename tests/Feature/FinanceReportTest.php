<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\ExpenseType;
use App\Models\FinanceMember;
use App\Models\MonthlyPayroll;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FeatureService;
use App\Services\Finance\FinancePaymentHistory;
use App\Services\Finance\FinancePeriod;
use App\Services\Finance\FinanceReportService;
use App\Services\Finance\FinanceSettings;
use App\Services\Reports\ReportFileGenerator;
use App\Services\Reports\ReportTableReader;
use App\Support\ReportCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance module plan, Phase 6 — financial-year reports. All records are in
 * 2030-31, so real rows do not mix in. Dev DB, everything rolled back.
 */
class FinanceReportTest extends TestCase
{
    private const FY = ['period' => 'fy:2030'];

    private int $tenantId;

    private User $admin;

    private User $manager;

    private User $checker;

    private User $payer;

    /** @var \Illuminate\Support\Collection<int, User> */
    private $staff;

    private ExpenseType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 6')->orderBy('tenant_id')->value('tenant_id');
        app()->instance('current_tenant', Tenant::findOrFail($this->tenantId));
        DB::beginTransaction();
        FinanceMember::where('tenant_id', $this->tenantId)->delete();
        $this->admin = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'admin')->where('status', 1)->firstOrFail();
        $people = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', 1)->orderBy('id')->take(6)->get();
        [$this->manager, $this->checker, $this->payer] = [$people[0], $people[1], $people[2]];
        $this->staff = $people->slice(3)->values();
        $this->member($this->manager, ['level' => 'manager']);
        $this->member($this->checker, []);
        $this->member($this->payer, ['can_settle' => true]);
        foreach (['finance_module', 'payroll', 'expense_management'] as $key) {
            $this->feature($key, true);
        }
        app(FinanceSettings::class)->save($this->tenantId, now()->format('Y-m'), false);
        $this->type = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-'.uniqid(), 'status' => 1]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        app(FeatureService::class)->bust($this->tenantId);
        parent::tearDown();
    }

    private function feature(string $key, bool $on): void
    {
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenantId, 'feature_key' => $key], ['is_enabled' => $on, 'overridden_by' => 1]);
        app(FeatureService::class)->bust($this->tenantId);
    }

    /** @param array<string, mixed> $extra */
    private function member(User $user, array $extra): void
    {
        FinanceMember::create($extra + ['tenant_id' => $this->tenantId, 'user_id' => $user->id, 'level' => 'employee', 'status' => 'active']);
    }

    private function as(User $user): static
    {
        app('auth')->forgetGuards();

        return $this->actingAs($user)->withSession(['tenant_id' => $this->tenantId]);
    }

    /** @param array<string, mixed> $extra */
    private function slip(User $user, array $extra = []): MonthlyPayroll
    {
        return MonthlyPayroll::findOrFail(DB::table('monthly_payrolls')->insertGetId($extra + [
            'tenant_id' => $this->tenantId, 'user_id' => $user->id, 'payroll_month' => '2031-02', 'processing_date' => '2031-03-01', 'total_working_days' => 26,
            'gross_earnings' => 1000, 'net_payable' => 1000, 'payment_status' => 'processed', 'processed_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /** @param array<string, mixed> $extra */
    private function expense(User $user, float $amount, string $date, array $extra = []): Expense
    {
        return Expense::create($extra + ['tenant_id' => $this->tenantId, 'user_id' => $user->id, 'expense_type' => $this->type->id, 'amount' => $amount, 'date' => $date,
            'requirement_type' => 'reimbursement', 'status' => 'approved', 'approved_at' => '2031-03-06 10:00:00', 'description' => 'report test']);
    }

    private function pay(Expense $expense, float $amount, string $date, string $mode = 'cash', string $status = 'posted'): void
    {
        ExpensePayment::create(['tenant_id' => $this->tenantId, 'expense_id' => $expense->id, 'payment_date' => $date, 'amount' => $amount, 'payment_mode' => $mode,
            'paid_by' => $this->payer->id, 'created_by' => $this->payer->id, 'status' => $status]);
        if ($status === 'posted') {
            DB::table('expenses')->where('id', $expense->id)->update(['paid_amount' => DB::raw("paid_amount + {$amount}")]);
        }
    }

    /**
     * Feb salary 1000 net (80 of it a reimbursement), paid 10 Mar 2031: FY 2030-31.
     * Mar salary 600, paid 5 Apr 2031: next year by payment date, this year by month.
     * Expenses: 80 with the salary, 200 with 50 paid in March, 30 voided, one settlement.
     */
    private function year(): void
    {
        $slip = $this->slip($this->staff[0], ['gross_earnings' => 1300, 'total_deductions' => 300, 'employer_provident_fund' => 100, 'employer_esi' => 20,
            'payment_status' => 'paid', 'payment_date' => '2031-03-10', 'payment_mode' => 'Bank Transfer']);
        $this->slip($this->staff[1], ['payroll_month' => '2031-03', 'gross_earnings' => 700, 'net_payable' => 600, 'payment_status' => 'paid', 'payment_date' => '2031-04-05']);
        $this->slip($this->staff[2], ['payroll_month' => '2031-03', 'net_payable' => 400, 'gross_earnings' => 400]);
        $this->slip($this->payer, ['payroll_month' => '2031-03', 'payment_status' => 'cancelled']);

        $withSalary = $this->expense($this->staff[0], 80, '2031-02-20');
        $this->pay($withSalary, 80, '2031-03-10', 'payroll');
        DB::table('expense_payroll_links')->insert(['tenant_id' => $this->tenantId, 'expense_id' => $withSalary->id, 'user_id' => $this->staff[0]->id,
            'target_month' => '2031-02', 'monthly_payroll_id' => $slip->id, 'amount' => 80, 'status' => 'paid']);
        $part = $this->expense($this->staff[1], 200, '2031-03-01');
        $this->pay($part, 50, '2031-03-15');
        $this->pay($part, 30, '2031-03-16', 'upi', 'voided');
        $this->expense($this->staff[1], 999, '2031-03-01', ['requirement_type' => 'settlement']);
        $this->expense($this->staff[1], 888, '2031-03-01', ['status' => 'pending', 'approved_at' => null]);
    }

    /** @param array<string, mixed> $input @return array<string, float> */
    private function totals(array $input, ?User $user = null): array
    {
        $reports = app(FinanceReportService::class);

        return $reports->report($user ?? $this->admin, $reports->filters($input))['totals'];
    }

    public function test_periods(): void
    {
        $dates = function (mixed ...$args) {
            $p = FinancePeriod::from(...$args);

            return $p->from->toDateString().' '.$p->to->toDateString();
        };
        $this->assertSame('2026-04-01 2027-03-31', $dates('fy:2026'));
        $this->assertSame('2026-10-01 2027-03-31', $dates('h:2026-2'));
        $this->assertSame('2027-01-01 2027-03-31', $dates('q:2026-4'));
        $this->assertSame('2028-02-01 2028-02-29', $dates('m:2028-02'));
        $this->assertSame('2026-01-01 2026-12-31', $dates('cy:2026'));
        $this->assertSame('2026-05-02 2026-06-03', $dates('custom', '2026-06-03', '2026-05-02'));
        $this->assertSame('2026-05-02 2026-05-02', $dates(null, '2026-05-02', '2026-05-02'));
        $this->travelTo('2027-03-31 12:00:00');
        foreach (['fy:abc', 'm:2026-13', ['x'], null] as $bad) {
            $this->assertSame('2026-04-01 2027-03-31', $dates($bad));
        }
        $this->assertSame('2026-04-01 2027-03-31', $dates('custom', '2026-02-31', 'x'));
        $this->assertSame('fy:2026', array_key_first(FinancePeriod::options()['Financial Year']));
        $this->travelTo('2027-04-01 12:00:00');
        $this->assertSame('fy:2027', array_key_first(FinancePeriod::options()['Financial Year']));
        $this->assertSame(['q:2027-1'], array_slice(array_keys(FinancePeriod::options()['Quarter']), 0, 1));
        $this->travelBack();
    }

    public function test_paid_figures_count_money_once_and_match_payment_history(): void
    {
        $this->year();
        // Salary 1000 - 80, expenses 80 + 50. Cost: 1300 - 80 + 120 + 130.
        $this->assertSame(['salary' => 920.0, 'expense' => 130.0, 'total' => 1050.0, 'paid' => 1050.0, 'due' => 0.0, 'cost' => 1470.0], $this->totals(self::FY));
        $history = app(FinancePaymentHistory::class)->totals($this->admin, ['from' => '2030-04-01', 'to' => '2031-03-31']);
        $this->assertSame($history['total'], $this->totals(self::FY)['total']);
        $this->assertSame(600.0, $this->totals(['period' => 'fy:2031'])['total']);
        $this->assertSame(0.0, $this->totals(['period' => 'q:2030-3'])['total']);
    }

    public function test_figures_by_period_include_what_is_still_to_pay(): void
    {
        $this->year();
        $by = self::FY + ['basis' => 'period'];
        // Salary 920 + 600 + 400, expenses 80 + 200; unpaid: 400 + 150.
        $this->assertSame(['salary' => 1920.0, 'expense' => 280.0, 'total' => 2200.0, 'paid' => 1650.0, 'due' => 550.0, 'cost' => 2720.0], $this->totals($by));
        $this->assertSame(600.0, $this->totals($by + ['status' => 'due'])['total']);
        $this->assertSame(1600.0, $this->totals($by + ['status' => 'paid'])['total']);
        $this->assertSame(1050.0, $this->totals(self::FY + ['status' => 'due'])['total'], 'status only applies by period');
    }

    public function test_tables_and_filters(): void
    {
        $this->year();
        $reports = app(FinanceReportService::class);
        $sections = $reports->report($this->admin, $reports->filters(self::FY + ['basis' => 'period']))['sections'];
        $this->assertSame(['Feb 2031', 'Mar 2031'], array_column($sections['months']['rows'], 'label'));
        $this->assertSame([1000.0, 1200.0], array_column($sections['months']['rows'], 'total'));
        foreach ($sections as $key => $section) {
            $this->assertEqualsWithDelta($section['totals']['total'], array_sum(array_column($section['rows'], 'total')), 0.001, $key);
        }
        $this->assertSame([$this->type->name], array_column($sections['types']['rows'], 'label'));
        $this->assertSame(['expense', 'paid', 'due'], array_keys($sections['types']['columns']));
        $this->assertCount(3, $sections['employees']['rows']);

        $this->assertSame(1000.0, $this->totals(self::FY + ['user_id' => $this->staff[0]->id])['total']);
        $dept = DB::table('departments')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit dept', 'status' => 1, 'department_head' => $this->staff[1]->id]);
        DB::table('user_job_details')->where('user_id', $this->staff[1]->id)->update(['department' => $dept]);
        $this->assertSame(50.0, $this->totals(self::FY + ['department_id' => $dept])['total']);

        // A main type covers its sub-types, and has no salaries.
        $child = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit sub', 'status' => 1, 'parent_id' => $this->type->id]);
        $this->pay($this->expense($this->staff[2], 40, '2031-03-02', ['expense_type' => $child->id]), 40, '2031-03-20');
        $this->assertSame([0.0, 170.0], array_values(array_intersect_key($this->totals(self::FY + ['category_id' => $this->type->id]), ['salary' => 1, 'expense' => 1])));
        $this->assertSame(40.0, $this->totals(self::FY + ['category_id' => $child->id])['total']);
    }

    public function test_who_may_see_and_export(): void
    {
        $this->year();
        // May pay expenses, but not see salaries or export.
        $this->as($this->payer)->get(route('finance.reports.index', self::FY))->assertOk()->assertSee('130.00')->assertDontSee('Net Salary')->assertDontSee('920.00')
            ->assertDontSee(route('finance.reports.excel'), false);
        $this->get(route('finance.reports.index', self::FY + ['type' => 'salary']))->assertOk()->assertDontSee('920.00');
        $this->get(route('finance.reports.excel', self::FY))->assertRedirect(route('dashboard'));
        FinanceMember::where('user_id', $this->payer->id)->update(['can_export' => true]);
        $this->as($this->payer)->get(route('finance.reports.excel', self::FY + ['type' => 'salary']))->assertForbidden();
        $this->as($this->checker)->get(route('finance.reports.index'))->assertRedirect(route('dashboard'));
        $this->as($this->staff[0])->get(route('finance.reports.index'))->assertRedirect(route('dashboard'));
        $this->as($this->manager)->get(route('finance.reports.index').'?period[]=x&type[]=y&user_id[]=1&basis=z')->assertOk();
        $this->get(route('finance.reports.index', self::FY + ['basis' => 'period']))->assertOk()->assertSee('Still to Pay')->assertSee('2,200.00');

        DB::table('monthly_payrolls')->where('tenant_id', $this->tenantId)->where('payroll_month', 'like', '2031%')
            ->update(['tenant_id' => DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id')]);
        $this->assertSame(0.0, $this->totals(self::FY)['salary'], 'another company');
    }

    public function test_excel_and_pdf(): void
    {
        $this->year();
        $audit = $this->spy(AuditLogger::class);
        $this->as($this->manager);
        $file = $this->get(route('finance.reports.excel', self::FY))->assertOk()->assertDownload('finance-report-2030-04-01-to-2031-03-31.xlsx')->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive();
        $zip->open($file);
        $this->assertStringContainsString('<v>1050</v>', $zip->getFromName('xl/worksheets/sheet1.xml'), 'amounts are numbers, not text');
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet7.xml'));
        $zip->close();
        $this->get(route('finance.reports.pdf', self::FY))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline', $this->get(route('finance.reports.pdf', self::FY + ['print' => 1]))->assertOk()->headers->get('content-disposition'));
        $audit->shouldHaveReceived('record')->withArgs(fn (...$a) => $a[3] === 'finance.report_exported')->times(3);
    }

    public function test_scheduled_report_gives_the_same_file_to_admin_only(): void
    {
        $this->year();
        $hr = $this->staff[2];
        $hr->role = 'hr';
        $this->assertNotNull(ReportCatalog::denialReason('finance.all', $hr));
        $this->assertNull(ReportCatalog::denialReason('finance.all', $this->admin));

        $period = ReportCatalog::pickedQuery('finance.all', ['from' => '2031-03-01', 'to' => '2031-03-31'], CarbonImmutable::now());
        $file = app(ReportFileGenerator::class)->generateFor('finance.all', $period, [], $this->admin, app('current_tenant'));
        $table = app(ReportTableReader::class)->read($file['content'], $file['mime']);
        $this->assertSame(['Month', 'Net Salary', 'Expenses', 'Total', 'Company Cost'], $table['columns']);
        $this->assertSame(['Total', '920', '130', '1050', '1470'], end($table['rows']));

        $this->feature('payroll', false);
        app()->forgetScopedInstances();
        $this->assertNotNull(ReportCatalog::denialReason('finance.salary', $this->admin));
        $this->assertNull(ReportCatalog::denialReason('finance.expense', $this->admin));
    }
}
