<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\ExpenseType;
use App\Models\FinanceMember;
use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Models\SalarySettlement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FeatureService;
use App\Services\Finance\FinancePaymentHistory;
use App\Services\Finance\FinanceSettings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance module plan, Phase 5 — dashboard and one payment history for salaries
 * and expenses. Dates are in 2031 where possible, so real rows do not mix in.
 * Dev DB, everything rolled back.
 */
class FinanceOverviewTest extends TestCase
{
    private const RANGE = ['from' => '2031-03-01', 'to' => '2031-03-31'];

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

    /** A salary on a finance voucher paid on 10 Mar 2031. */
    private function settled(User $user, float $amount, bool $reversed = false): SalarySettlement
    {
        $slip = $this->slip($user, ['net_payable' => $amount, 'payment_status' => $reversed ? 'processed' : 'paid', 'payment_date' => $reversed ? null : '2031-03-10']);
        $review = FinanceReview::create(['tenant_id' => $this->tenantId, 'subject_type' => 'salary', 'subject_id' => $slip->id, 'user_id' => $user->id,
            'period' => '2031-02', 'amount' => $amount, 'status' => $reversed ? 'in_review' : 'settled']);
        $voucher = SalarySettlement::create(['tenant_id' => $this->tenantId, 'voucher_number' => 'SV-T'.$slip->id, 'payment_date' => '2031-03-10', 'payment_mode' => 'Bank Transfer',
            'transaction_reference' => 'UTR-'.$slip->id, 'total_amount' => $amount, 'line_count' => 1, 'idempotency_key' => uniqid('t', true), 'settled_by' => $this->payer->id]);
        $voucher->items()->create(['tenant_id' => $this->tenantId, 'finance_review_id' => $review->id, 'monthly_payroll_id' => $slip->id, 'active_payroll_id' => $reversed ? null : $slip->id,
            'user_id' => $user->id, 'payroll_month' => '2031-02', 'amount' => $amount, 'transaction_reference' => 'UTR-'.$slip->id]
            + ($reversed ? ['reversed_by' => $this->manager->id, 'reversed_at' => '2031-03-12 10:00:00', 'reversal_reason' => 'wrong account'] : []));

        return $voucher;
    }

    private function expensePayment(User $user, float $amount, string $mode, string $status = 'posted'): Expense
    {
        $expense = Expense::create(['tenant_id' => $this->tenantId, 'user_id' => $user->id, 'expense_type' => $this->type->id, 'amount' => $amount, 'date' => '2031-03-05',
            'requirement_type' => 'reimbursement', 'status' => 'complete', 'paid_amount' => $amount, 'description' => 'overview test']);
        ExpensePayment::create(['tenant_id' => $this->tenantId, 'expense_id' => $expense->id, 'payment_date' => '2031-03-15', 'amount' => $amount, 'payment_mode' => $mode,
            'reference_number' => 'EXP-REF', 'paid_by' => $this->payer->id, 'created_by' => $this->payer->id, 'status' => $status]
            + ($status === 'voided' ? ['voided_by' => $this->manager->id, 'voided_at' => now(), 'void_reason' => 'entered twice'] : []));

        return $expense;
    }

    public function test_every_payment_is_listed_and_money_is_counted_once(): void
    {
        $voucher = $this->settled($this->staff[0], 1000);
        $this->settled($this->staff[1], 700, reversed: true);
        $this->slip($this->staff[2], ['net_payable' => 400, 'payment_status' => 'paid', 'payment_date' => '2031-03-20', 'payment_mode' => 'Cash']); // paid by HR, no voucher
        $this->slip($this->payer); // processed only: not a payment
        $this->expensePayment($this->staff[0], 50, 'bank_transfer');
        $this->expensePayment($this->staff[0], 80, 'payroll'); // part of the 1000
        $this->expensePayment($this->staff[0], 30, 'upi', 'voided');

        $history = app(FinancePaymentHistory::class);
        $this->assertSame(['total' => 1450.0, 'salary' => 1400.0, 'expense' => 50.0, 'reversed' => 730.0, 'with_salary' => 80.0], $history->totals($this->admin, self::RANGE));
        $this->assertCount(6, $history->all($this->admin, self::RANGE));

        $page = $this->as($this->manager)->get(route('finance.payments.index', self::RANGE))->assertOk();
        $page->assertSee($voucher->voucher_number)->assertSee('wrong account')->assertSee('entered twice')->assertSee('Included in salary')->assertSee('₹1,450.00');

        $count = fn (array $f) => $history->all($this->admin, $f + self::RANGE)->count();
        $this->assertSame([3, 3, 2, 4], [$count(['kind' => 'salary']), $count(['kind' => 'expense']), $count(['state' => 'reversed']), $count(['state' => 'paid'])]);
        $this->assertSame([3, 1, 1], [$count(['mode' => 'Bank Transfer']), $count(['mode' => 'With Salary']), $count(['search' => $voucher->voucher_number])]);
        $this->assertSame(4, $count(['search' => $this->staff[0]->name]) - $count(['search' => $this->staff[0]->name.'-nobody']));
        $this->assertSame(0, $history->all($this->admin, ['from' => '2031-04-01', 'to' => '2031-04-30'])->count());
    }

    public function test_bad_filters_fall_back_instead_of_failing(): void
    {
        $history = app(FinancePaymentHistory::class);
        $this->assertSame([now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()], $history->range(['from' => '2031-99-99', 'to' => ['x']]));
        $this->assertSame(['2031-03-01', '2031-03-31'], $history->range(['from' => '2031-03-31', 'to' => '2031-03-01']));
        $this->as($this->manager)->get(route('finance.payments.index').'?from=abc&kind[]=x&mode[]=y&search[]=z&state=foo')->assertOk();
    }

    public function test_who_sees_which_payments(): void
    {
        $this->settled($this->staff[0], 1000);
        $expense = $this->expensePayment($this->staff[0], 50, 'cash');

        // Settles expenses but may not see salaries.
        $this->as($this->payer)->get(route('finance.payments.index', self::RANGE + ['kind' => 'salary']))->assertOk()->assertDontSee('1,000.00');
        $this->get(route('finance.payments.index', self::RANGE))->assertOk()->assertSee($expense->expense_number)->assertDontSee('1,000.00');
        $this->get(route('finance.payments.csv', self::RANGE))->assertRedirect(route('dashboard'));

        // A checker only: dashboard yes, payments no.
        $this->as($this->checker)->get(route('finance.payments.index'))->assertRedirect(route('dashboard'));
        $this->get(route('finance.dashboard'))->assertOk()->assertDontSee('Paid in the Last 6 Months')->assertDontSee('Who Has the Work');
        $this->as($this->staff[0])->get(route('finance.dashboard'))->assertRedirect(route('dashboard'));

        $csv = $this->as($this->manager)->get(route('finance.payments.csv', self::RANGE))->assertOk()->streamedContent();
        $this->assertStringContainsString('1000.00', $csv);
        $this->assertStringContainsString($expense->expense_number, $csv);
        $this->assertCount(3, array_filter(explode("\n", trim($csv))));

        $this->feature('payroll', false);
        $this->assertSame(['expense'], app(FinancePaymentHistory::class)->kindsFor($this->admin));
    }

    public function test_another_companys_payments_never_show(): void
    {
        $voucher = $this->settled($this->staff[0], 1000);
        $this->expensePayment($this->staff[0], 50, 'cash');
        $other = (int) DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id');
        DB::table('salary_settlement_items')->where('salary_settlement_id', $voucher->id)->update(['tenant_id' => $other]);
        DB::table('monthly_payrolls')->where('payroll_month', '2031-02')->where('tenant_id', $this->tenantId)->update(['tenant_id' => $other]);
        DB::table('expense_payments')->where('reference_number', 'EXP-REF')->update(['tenant_id' => $other]);
        $this->assertCount(0, app(FinancePaymentHistory::class)->all($this->admin, self::RANGE));
    }

    public function test_dashboard_shows_queues_waiting_and_workload(): void
    {
        $slip = $this->slip($this->staff[0], ['payroll_month' => '2031-03', 'net_payable' => 45678]);
        $expense = Expense::create(['tenant_id' => $this->tenantId, 'user_id' => $this->staff[1]->id, 'expense_type' => $this->type->id, 'amount' => 500, 'date' => now()->toDateString(),
            'requirement_type' => 'reimbursement', 'status' => 'approved', 'approved_at' => now(), 'description' => 'overview test']);

        $view = $this->as($this->manager)->get(route('finance.dashboard'))->assertOk();
        $review = FinanceReview::where('subject_type', 'salary')->where('subject_id', $slip->id)->firstOrFail(); // picked up by opening the dashboard
        $this->assertGreaterThanOrEqual(45678.0, $view->viewData('queues')['salary']['in_review']['amount']);
        $this->assertTrue(FinanceReview::where('subject_type', 'expense')->where('subject_id', $expense->id)->exists());
        $this->assertCount(6, $view->viewData('trend'));

        // The oldest comes first; assigning does not restart its clock.
        DB::table('finance_events')->where('finance_review_id', $review->id)->update(['created_at' => now()->subDays(400)]);
        $this->postJson(route('finance.salary.assign'), ['ids' => [$review->id], 'user_id' => $this->manager->id])->assertOk();
        $view = $this->get(route('finance.dashboard'))->assertOk()->assertSee('400 days');
        $this->assertSame($review->id, $view->viewData('waiting')->first()->id);
        $mine = collect($view->viewData('workload'))->firstWhere('user_id', $this->manager->id);
        $this->assertSame([1, 0, 0, 1], [$mine['in_review'], $mine['on_hold'], $mine['ready'], $mine['total']]);
        $this->assertNotNull(collect($view->viewData('workload'))->firstWhere('user_id', null));

        // A checker sees only their own expense work and no salary.
        $view = $this->as($this->checker)->get(route('finance.dashboard'))->assertOk()->assertDontSee('45,678');
        $this->assertSame(['expense'], array_keys($view->viewData('queues')));
        $this->assertCount(0, $view->viewData('waiting'));
    }
}
