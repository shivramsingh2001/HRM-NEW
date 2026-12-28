<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpensePayrollLink;
use App\Models\ExpenseType;
use App\Models\FinanceEvent;
use App\Models\FinanceMember;
use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Models\SalarySettlement;
use App\Models\SalarySettlementItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FeatureService;
use App\Services\Finance\FinanceSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Finance module plan, Phase 3 — HR processes, Finance checks and pays, and a
 * wrong payment is reversed. Dev DB, everything rolled back.
 */
class FinanceSalarySettlementTest extends TestCase
{
    private const MONTH = '2031-03';

    private int $tenantId;

    private User $admin;

    private User $manager;

    private User $checker;

    private User $payer;

    /** @var \Illuminate\Support\Collection<int, User> employees whose salary is paid */
    private $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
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
        $this->member($this->checker, ['can_view_salary' => true]);
        $this->member($this->payer, ['can_view_salary' => true, 'can_settle' => true]);
        foreach (['finance_module', 'payroll'] as $key) {
            $this->feature($key, true);
        }
        app(FinanceSettings::class)->save($this->tenantId, self::MONTH, false);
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

    private function slip(User $user, array $extra = []): MonthlyPayroll
    {
        return MonthlyPayroll::findOrFail(DB::table('monthly_payrolls')->insertGetId($extra + [
            'tenant_id' => $this->tenantId, 'user_id' => $user->id, 'payroll_month' => self::MONTH, 'processing_date' => '2031-03-31',
            'total_working_days' => 26, 'gross_earnings' => 50000, 'total_deductions' => 5000, 'net_payable' => 45000.50,
            'payment_status' => 'pending', 'processed_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function process(MonthlyPayroll $slip): FinanceReview
    {
        $this->as($this->admin)->patch(route('monthly-payrolls.status', $slip->id), ['payment_status' => 'processed'])->assertSessionHas('success');

        return $this->review($slip);
    }

    private function review(MonthlyPayroll $slip): FinanceReview
    {
        return FinanceReview::where('subject_type', 'salary')->where('subject_id', $slip->id)->firstOrFail();
    }

    /** Processed by HR and verified by the finance manager. */
    private function ready(User $user, array $extra = []): FinanceReview
    {
        $review = $this->process($this->slip($user, $extra));
        $this->as($this->manager)->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertOk();

        return $review->fresh();
    }

    private function pay(User $by, array $reviews, array $extra = [])
    {
        return $this->as($by)->post(route('finance.salary.settle'), $extra + [
            'ids' => collect($reviews)->pluck('id')->all(), 'payment_date' => now()->toDateString(), 'payment_mode' => 'Bank Transfer',
            'transaction_reference' => 'UTR-1', 'idempotency_key' => uniqid('k', true),
        ], ['Accept' => 'application/json']);
    }

    public function test_the_whole_flow_from_hr_to_paid(): void
    {
        $slip = $this->slip($this->staff[0]);
        $review = $this->process($slip);
        $this->assertSame(['in_review', '45000.50', self::MONTH], [$review->status, $review->amount, $review->period]);

        $this->as($this->manager)->postJson(route('finance.salary.assign'), ['ids' => [$review->id], 'user_id' => $this->checker->id])->assertOk();
        $this->as($this->checker)->get(route('finance.salary.index'))->assertOk()->assertSee($this->staff[0]->name);
        $this->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertOk();
        $this->assertSame(['ready', $this->checker->id], [$review->fresh()->status, (int) $review->fresh()->verified_by]);

        $res = $this->pay($this->payer, [$review], ['proof' => UploadedFile::fake()->image('utr.png')])->assertOk();
        $voucher = SalarySettlement::latest('id')->firstOrFail();
        $slip->refresh();
        $this->assertSame(['paid', 'Bank Transfer', 'UTR-1', now()->toDateString()],
            [$slip->payment_status, $slip->payment_mode, $slip->transaction_reference, $slip->payment_date->toDateString()]);
        $this->assertSame('settled', $review->fresh()->status);
        $this->assertSame(['45000.50', 1], [$voucher->total_amount, $voucher->line_count]);
        $this->assertStringStartsWith('SV-', $voucher->voucher_number);
        $this->assertSame(['received', 'assigned', 'verified', 'paid'], FinanceEvent::where('finance_review_id', $review->id)->orderBy('id')->pluck('action')->all());

        // Voucher pages, bank file, PDF and proof.
        $this->get($res->json('url'))->assertOk()->assertSee($voucher->voucher_number)->assertSee('UTR-1');
        $this->get(route('finance.vouchers.index', ['search' => 'UTR-1']))->assertOk()->assertSee($voucher->voucher_number);
        $this->assertStringContainsString('45000.50', $this->get(route('finance.vouchers.csv', $voucher->id))->assertOk()->streamedContent());
        $this->assertStringContainsString('application/pdf', (string) $this->get(route('finance.vouchers.pdf', $voucher->id))->assertOk()->headers->get('Content-Type'));
        $this->get(route('finance.vouchers.proof', $voucher->id))->assertOk();
        $this->get(route('finance.salary.show', $review->id))->assertStatus(404); // not assigned to the payer, and no longer ready
        $this->as($this->manager)->get(route('finance.salary.show', $review->id))->assertOk()->assertSee('Payment')->assertSee($voucher->voucher_number);
        $this->assertStringContainsString('application/pdf', (string) $this->get(route('finance.salary.payslip', $review->id))->assertOk()->headers->get('Content-Type'));
    }

    public function test_hr_cannot_mark_it_paid_and_older_months_keep_the_old_way(): void
    {
        $slip = $this->slip($this->staff[0]);
        $paid = ['payment_status' => 'paid', 'payment_date' => now()->toDateString(), 'payment_mode' => 'Cash'];
        foreach (['pending', 'processed'] as $status) {
            DB::table('monthly_payrolls')->where('id', $slip->id)->update(['payment_status' => $status]);
            $this->as($this->admin)->patch(route('monthly-payrolls.status', $slip->id), $paid)->assertSessionHas('error');
            $this->post(route('monthly-payrolls.bulk-update'), $paid + ['ids' => [$slip->id]])->assertSessionHas('error');
            $this->assertSame($status, $slip->fresh()->payment_status);
        }

        $old = $this->slip($this->staff[1], ['payroll_month' => '2031-02']);
        $this->patch(route('monthly-payrolls.status', $old->id), $paid)->assertSessionHas('success');
        $this->assertSame('paid', $old->fresh()->payment_status);
        $this->assertFalse(FinanceReview::where('subject_id', $old->id)->exists());

        $this->feature('finance_module', false);
        $this->patch(route('monthly-payrolls.status', $slip->id), $paid)->assertSessionHas('success');
        $this->assertSame('paid', $slip->fresh()->payment_status, 'module off: HR pays as before');
    }

    public function test_verifier_cannot_pay_unless_the_company_allows_it(): void
    {
        $review = $this->ready($this->staff[0]);
        $this->pay($this->manager, [$review])->assertStatus(422);
        $this->assertSame('ready', $review->fresh()->status);

        app(FinanceSettings::class)->save($this->tenantId, self::MONTH, true);
        $this->pay($this->manager, [$review])->assertOk();
    }

    public function test_nobody_handles_their_own_salary(): void
    {
        $own = $this->process($this->slip($this->manager));
        $this->as($this->manager)->postJson(route('finance.salary.verify'), ['ids' => [$own->id]])->assertStatus(422);
        $this->postJson(route('finance.salary.hold'), ['ids' => [$own->id], 'reason' => 'testing own hold'])->assertStatus(422);
        $this->as($this->admin)->postJson(route('finance.salary.verify'), ['ids' => [$own->id]])->assertOk();
        $this->pay($this->manager, [$own])->assertStatus(422);
        $this->pay($this->payer, [$own])->assertOk();
        $voucher = SalarySettlement::latest('id')->firstOrFail();
        $this->as($this->manager)->postJson(route('finance.vouchers.reverse', $voucher->id), ['reason' => 'my own payment'])->assertStatus(422);

        $adminSlip = $this->process($this->slip($this->admin));
        $this->as($this->admin)->postJson(route('finance.salary.verify'), ['ids' => [$adminSlip->id]])->assertStatus(422);
        $this->as($this->manager)->postJson(route('finance.salary.assign'), ['ids' => [$adminSlip->id, $this->process($this->slip($this->checker))->id], 'user_id' => $this->checker->id])
            ->assertStatus(200);
        $this->as($this->manager)->postJson(route('finance.salary.assign'), ['ids' => [$this->review(MonthlyPayroll::where('user_id', $this->checker->id)->where('payroll_month', self::MONTH)->first())->id], 'user_id' => $this->checker->id])
            ->assertStatus(422);
    }

    public function test_a_salary_is_paid_once_and_a_run_is_all_or_nothing(): void
    {
        $a = $this->ready($this->staff[0]);
        $b = $this->process($this->slip($this->staff[1])); // not verified
        $before = SalarySettlement::count();
        $this->pay($this->payer, [$a])->assertOk();
        $this->pay($this->payer, [$a])->assertStatus(422);
        $this->assertSame($before + 1, SalarySettlement::count());

        $c = $this->ready($this->staff[2]);
        $this->pay($this->admin, [$c, $b])->assertStatus(422);
        $this->assertSame(['ready', 'in_review'], [$c->fresh()->status, $b->fresh()->status]);

        // The same form sent twice makes one voucher.
        $this->pay($this->payer, [$c], ['idempotency_key' => 'same-key'])->assertOk();
        $this->pay($this->payer, [$c], ['idempotency_key' => 'same-key'])->assertOk()->assertJsonFragment(['status' => true]);
        $this->assertSame($before + 2, SalarySettlement::count());

        // Last line of defence: the database refuses a second standing payment.
        $item = SalarySettlementItem::whereNotNull('active_payroll_id')->latest('id')->firstOrFail();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $item->replicate()->save();
    }

    public function test_reference_rules(): void
    {
        $a = $this->ready($this->staff[0]);
        $b = $this->ready($this->staff[1]);
        $this->pay($this->payer, [$a, $b], ['transaction_reference' => null, 'references' => [$a->id => 'A-1']])->assertStatus(422);
        $this->pay($this->payer, [$a, $b], ['transaction_reference' => 'COMMON', 'references' => [$a->id => 'A-1']])->assertOk();
        $this->assertSame(['A-1', 'COMMON'], [MonthlyPayroll::find($a->subject_id)->transaction_reference, MonthlyPayroll::find($b->subject_id)->transaction_reference]);

        $c = $this->ready($this->staff[2]);
        $this->pay($this->payer, [$c], ['payment_date' => now()->addDay()->toDateString()])->assertStatus(422);
        $this->pay($this->payer, [$c], ['payment_mode' => 'Cash', 'transaction_reference' => null])->assertOk();
    }

    public function test_reversal_keeps_the_voucher_and_sends_the_salary_back(): void
    {
        $a = $this->ready($this->staff[0]);
        $b = $this->ready($this->staff[1]);
        $this->pay($this->payer, [$a, $b])->assertOk();
        $voucher = SalarySettlement::latest('id')->firstOrFail();
        $item = $voucher->items()->where('finance_review_id', $a->id)->firstOrFail();
        $url = route('finance.vouchers.reverse', $voucher->id);

        // HR can't undo a finance payment, and a finance employee can't reverse.
        $this->as($this->admin)->post(route('monthly-payrolls.reopen', $a->subject_id), ['reason' => 'try to reopen'])->assertSessionHas('error');
        $this->as($this->payer)->postJson($url, ['reason' => 'wrong amount'])->assertForbidden();
        $this->as($this->manager)->postJson($url, ['item_ids' => [$item->id]])->assertStatus(422);
        $this->postJson($url, ['item_ids' => [$item->id], 'reason' => 'wrong account'])->assertOk();

        $slip = MonthlyPayroll::find($a->subject_id);
        $this->assertSame(['processed', null, null], [$slip->payment_status, $slip->payment_date, $slip->transaction_reference]);
        $this->assertSame(['in_review', null], [$a->fresh()->status, $a->fresh()->verified_by]);
        $item->refresh();
        $this->assertSame([null, 'wrong account', '45000.50'], [$item->active_payroll_id, $item->reversal_reason, $item->amount]);
        $this->assertSame('90001.00', $voucher->fresh()->total_amount, 'the voucher itself never changes');
        $this->assertSame('paid', MonthlyPayroll::find($b->subject_id)->payment_status);
        $log = DB::table('payroll_audit_logs')->where('auditable_id', $slip->id)->where('action', 'reopened')->first();
        $this->assertStringContainsString($voucher->voucher_number, $log->new_values);
        $this->assertStringContainsString('UTR-1', $log->old_values);
        $this->postJson($url, ['item_ids' => [$item->id], 'reason' => 'second time'])->assertStatus(422);

        // HR corrects it, Finance checks again and pays again.
        $this->as($this->admin)->post(route('monthly-payrolls.reopen', $slip->id), ['reason' => 'fix the HRA'])->assertRedirect(route('monthly-payrolls.edit', $slip->id));
        $this->assertSame('returned', $a->fresh()->status);
        $slip->fresh()->update(['net_payable' => 40000]);
        $this->assertSame('40000.00', $this->process($slip)->amount);
        $this->as($this->manager)->postJson(route('finance.salary.verify'), ['ids' => [$a->id]])->assertOk();
        $this->pay($this->payer, [$a])->assertOk();
        $this->assertSame(2, SalarySettlementItem::where('monthly_payroll_id', $slip->id)->count());
        $this->as($this->manager)->get(route('finance.vouchers.show', $voucher->id))->assertOk()->assertSee('wrong account');
    }

    public function test_hold_release_and_returning_to_hr(): void
    {
        $slip = $this->slip($this->staff[0]);
        $review = $this->process($slip);
        $this->as($this->manager)->postJson(route('finance.salary.hold'), ['ids' => [$review->id]])->assertStatus(422);
        $this->postJson(route('finance.salary.hold'), ['ids' => [$review->id], 'reason' => 'Leave count looks wrong'])->assertOk();
        $this->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertStatus(422);

        $this->as($this->admin)->get(route('monthly-payrolls.index', ['month' => self::MONTH]))->assertOk()->assertSee('Leave count looks wrong');
        $this->get(route('monthly-payrolls.show', $slip->id))->assertOk()->assertSee('Leave count looks wrong');

        $this->as($this->manager)->postJson(route('finance.salary.release'), ['ids' => [$review->id]])->assertOk();
        $this->assertSame(['in_review', null], [$review->fresh()->status, $review->fresh()->hold_reason]);

        $this->as($this->admin)->post(route('monthly-payrolls.reopen', $slip->id), ['reason' => 'fix leave count']);
        $this->assertSame('returned', $review->fresh()->status);
        $this->as($this->manager)->get(route('finance.salary.show', $review->id))->assertNotFound();
    }

    public function test_a_changed_payslip_is_not_verified_or_paid(): void
    {
        $review = $this->ready($this->staff[0]);
        DB::table('monthly_payrolls')->where('id', $review->subject_id)->update(['net_payable' => 99999]);
        $this->pay($this->payer, [$review])->assertStatus(422);

        $negative = $this->process($this->slip($this->staff[1], ['net_payable' => -10]));
        $this->as($this->manager)->postJson(route('finance.salary.verify'), ['ids' => [$negative->id]])->assertStatus(422);
    }

    public function test_who_sees_what(): void
    {
        $review = $this->process($this->slip($this->staff[0]));
        // Not assigned, not ready: only the manager and admin see it.
        foreach ([$this->checker, $this->payer] as $user) {
            $this->as($user)->get(route('finance.salary.show', $review->id))->assertNotFound();
            $this->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertStatus(422);
            $this->postJson(route('finance.salary.assign'), ['ids' => [$review->id], 'user_id' => $user->id])->assertForbidden();
        }
        $this->as($this->checker)->get(route('finance.salary.pay'))->assertRedirect(route('dashboard'));
        $this->as($this->staff[1])->get(route('finance.salary.index'))->assertRedirect(route('dashboard'));

        $this->as($this->manager)->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertOk();
        $this->as($this->payer)->get(route('finance.salary.pay'))->assertOk()->assertSee($this->staff[0]->name);

        // Finance employee without the salary right: no salary page at all, even with "settle".
        FinanceMember::where('user_id', $this->payer->id)->firstOrFail()->update(['can_view_salary' => false]);
        $this->as($this->payer)->get(route('finance.salary.pay'))->assertRedirect(route('dashboard'));
    }

    public function test_payslips_processed_before_finance_was_switched_on_are_picked_up(): void
    {
        $slip = $this->slip($this->staff[0], ['payment_status' => 'processed']);
        $old = $this->slip($this->staff[1], ['payment_status' => 'processed', 'payroll_month' => '2031-02']);
        $this->as($this->manager)->get(route('finance.salary.index'))->assertOk()->assertSee($this->staff[0]->name);
        $this->get(route('finance.salary.index'))->assertOk();
        $this->assertSame(1, FinanceReview::where('subject_id', $slip->id)->count());
        $this->assertFalse(FinanceReview::where('subject_id', $old->id)->exists());
    }

    public function test_a_finance_payment_can_be_reopened_by_hr_only_after_the_module_is_switched_off(): void
    {
        $review = $this->ready($this->staff[0]);
        $this->pay($this->payer, [$review])->assertOk();
        $this->feature('finance_module', false);
        $this->as($this->admin)->post(route('monthly-payrolls.reopen', $review->subject_id), ['reason' => 'module was removed'])
            ->assertRedirect(route('monthly-payrolls.edit', $review->subject_id));
        $item = SalarySettlementItem::where('monthly_payroll_id', $review->subject_id)->firstOrFail();
        $this->assertSame([null, 'module was removed'], [$item->active_payroll_id, $item->reversal_reason]);
        $this->assertSame('returned', $review->fresh()->status);
    }

    public function test_reimbursements_on_the_payslip_are_paid_and_reversed_with_it(): void
    {
        $type = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-'.uniqid(), 'status' => 1]);
        $expense = Expense::create(['tenant_id' => $this->tenantId, 'user_id' => $this->staff[0]->id, 'expense_type_id' => $type->id, 'expense_type' => $type->id,
            'expense_number' => 'T-'.uniqid(), 'amount' => 500, 'paid_amount' => 0, 'date' => now()->toDateString(), 'requirement_type' => 'reimbursement',
            'status' => 'approved', 'description' => 'finance test', 'payout_channel' => 'payroll']);
        $slip = $this->slip($this->staff[0]);
        ExpensePayrollLink::create(['tenant_id' => $this->tenantId, 'expense_id' => $expense->id, 'user_id' => $this->staff[0]->id, 'target_month' => self::MONTH,
            'amount' => 500, 'status' => 'linked', 'monthly_payroll_id' => $slip->id, 'linked_at' => now(), 'created_by' => $this->admin->id]);

        $review = $this->process($slip);
        $this->as($this->manager)->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertOk();
        $this->pay($this->payer, [$review])->assertOk();
        $this->assertSame('complete', $expense->fresh()->status);

        $voucher = SalarySettlement::latest('id')->firstOrFail();
        $this->as($this->manager)->postJson(route('finance.vouchers.reverse', $voucher->id), ['reason' => 'bank returned it'])->assertOk();
        $this->assertSame('approved', $expense->fresh()->status);
    }

    public function test_another_companys_records_are_out_of_reach_and_history_cannot_change(): void
    {
        $review = $this->ready($this->staff[0]);
        $this->pay($this->payer, [$review])->assertOk();
        $voucher = SalarySettlement::latest('id')->firstOrFail();
        $event = FinanceEvent::where('finance_review_id', $review->id)->firstOrFail();
        try {
            $event->update(['note' => 'changed']);
            $this->fail('history must not change');
        } catch (\LogicException) {
        }

        $other = (int) DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id');
        DB::table('salary_settlements')->where('id', $voucher->id)->update(['tenant_id' => $other]);
        DB::table('finance_reviews')->where('id', $review->id)->update(['tenant_id' => $other, 'status' => 'in_review']);
        $this->as($this->admin);
        foreach (['show', 'csv', 'pdf', 'proof'] as $page) {
            $this->get(route('finance.vouchers.'.$page, $voucher->id))->assertNotFound();
        }
        $this->postJson(route('finance.vouchers.reverse', $voucher->id), ['reason' => 'not mine'])->assertNotFound();
        $this->get(route('finance.salary.show', $review->id))->assertNotFound();
        $this->postJson(route('finance.salary.verify'), ['ids' => [$review->id]])->assertStatus(422);
    }
}
