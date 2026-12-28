<?php

namespace Tests\Feature;

use App\Exceptions\ExpenseException;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpensePaymentBatch;
use App\Models\ExpensePayrollLink;
use App\Models\ExpenseType;
use App\Models\FinanceEvent;
use App\Models\FinanceMember;
use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Expense\ExpenseReimbursementPayrollService;
use App\Services\Expense\ExpenseService;
use App\Services\FeatureService;
use App\Services\Finance\FinanceSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Finance module plan, Phase 4 — approved advances and reimbursements are
 * verified and paid by Finance. Dev DB, everything rolled back.
 */
class FinanceExpenseCheckTest extends TestCase
{
    private int $tenantId;

    private User $admin;

    private User $manager;

    private User $checker;

    private User $payer;

    /** @var \Illuminate\Support\Collection<int, User> employees whose expenses are paid */
    private $staff;

    private ExpenseType $type;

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
        $this->member($this->checker, []);
        $this->member($this->payer, ['can_settle' => true]);
        DB::table('tenants')->where('id', $this->tenantId)->update(['payroll_dynamic_ui_enabled' => 1]);
        foreach (['finance_module', 'payroll', 'expense_management', 'expense_bulk_payment', 'expense_payroll_link'] as $key) {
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
    private function expense(User $user, array $extra = []): Expense
    {
        return Expense::create($extra + ['tenant_id' => $this->tenantId, 'user_id' => $user->id, 'expense_type' => $this->type->id, 'amount' => 500,
            'date' => now()->toDateString(), 'requirement_type' => 'reimbursement', 'status' => 'pending', 'description' => 'finance test']);
    }

    /** Approved the normal way, by the admin. @param array<string, mixed> $extra */
    private function approved(User $user, array $extra = []): Expense
    {
        $expense = $this->expense($user, $extra);
        app(ExpenseService::class)->decide($expense->id, $this->admin, 'approved', null);

        return $expense->fresh();
    }

    private function review(Expense $expense): ?FinanceReview
    {
        return FinanceReview::where('subject_type', 'expense')->where('subject_id', $expense->id)->first();
    }

    /** Approved and verified by the finance manager. @param array<string, mixed> $extra */
    private function ready(User $user, array $extra = []): Expense
    {
        $expense = $this->approved($user, $extra);
        $this->as($this->manager)->postJson(route('finance.expense.verify'), ['ids' => [$this->review($expense)->id]])->assertOk();

        return $expense;
    }

    /** @param array<int, int|float|string> $amounts expense id => amount @param array<string, mixed> $extra */
    private function pay(User $by, array $amounts, array $extra = [])
    {
        return $this->as($by)->postJson(route('finance.expense.settle'), $extra + [
            'ids' => array_keys($amounts), 'amounts' => $amounts, 'payment_date' => now()->toDateString(), 'payment_mode' => 'bank_transfer',
            'reference_number' => 'UTR-9', 'idempotency_key' => uniqid('k', true),
        ]);
    }

    /** The old Expense → Payments form. */
    private function payOldWay(User $by, Expense $expense, array $extra = [])
    {
        return $this->as($by)->postJson(route('expense.payments.store'), $extra + ['payment_type' => $expense->requirement_type,
            $expense->requirement_type.'_expense_id' => $expense->id, 'payment_date' => now()->toDateString(), 'amount' => 500,
            'payment_mode' => 'bank_transfer', 'reference_number' => 'OLD-1']);
    }

    public function test_the_whole_flow_from_approval_to_paid(): void
    {
        $expense = $this->approved($this->staff[0]);
        $review = $this->review($expense);
        $this->assertSame(['in_review', '500.00', now()->format('Y-m')], [$review->status, $review->amount, $review->period]);

        $this->as($this->manager)->postJson(route('finance.expense.assign'), ['ids' => [$review->id], 'user_id' => $this->checker->id])->assertOk();
        $this->as($this->checker)->get(route('finance.expense.index', ['search' => $expense->expense_number]))->assertOk()->assertSee($expense->expense_number);
        $this->get(route('finance.expense.show', $review->id))->assertOk()->assertSee($this->type->name);
        $this->postJson(route('finance.expense.verify'), ['ids' => [$review->id]])->assertOk();

        $this->as($this->payer)->get(route('finance.expense.pay'))->assertOk()->assertSee($expense->expense_number);
        $res = $this->pay($this->payer, [$expense->id => 500])->assertOk();
        $this->assertSame(['complete', '500.00'], [$expense->fresh()->status, $expense->fresh()->paid_amount]);
        $this->assertSame('settled', $review->fresh()->status);
        $this->assertSame(['received', 'assigned', 'verified', 'paid'], FinanceEvent::where('finance_review_id', $review->id)->orderBy('id')->pluck('action')->all());

        // The voucher pages open for a finance employee who has no expense "manage" permission.
        $batch = ExpensePaymentBatch::latest('id')->firstOrFail();
        $this->get($res->json('url'))->assertOk()->assertSee($batch->voucher_number)->assertDontSee('id="voidReason"', false);
        $this->get(route('finance.expense-vouchers.index'))->assertOk()->assertSee($batch->voucher_number);
        $this->get(route('finance.expense-vouchers.csv', $batch->id))->assertOk()->assertSee('500.00');
        $this->get(route('finance.expense-vouchers.pdf', $batch->id))->assertOk();
        $this->as($this->manager)->get(route('finance.expense-vouchers.show', $batch->id))->assertOk()->assertSee('id="voidReason"', false);
        $this->get(route('finance.expense.show', $review->id))->assertOk()->assertSee($batch->voucher_number);
    }

    public function test_the_old_payment_pages_obey_the_same_rules(): void
    {
        $expense = $this->approved($this->staff[0]);
        $this->payOldWay($this->admin, $expense)->assertStatus(403);
        $line = ['lines' => [['expense_id' => $expense->id, 'amount' => 500]]];
        $this->postJson(route('expense.payments.batch.preview'), $line)->assertOk()->assertJson(['valid' => false]);
        $this->postJson(route('expense.payments.batch.store'), $line + ['payment_date' => now()->toDateString(), 'payment_mode' => 'cash', 'idempotency_key' => uniqid()])->assertStatus(403);
        $this->getJson(route('expense.payments.batch.payable', ['user_id' => $expense->user_id]))->assertOk()->assertJsonMissing(['expense_number' => $expense->expense_number]);
        $this->get(route('expense.payments.index'))->assertOk()->assertSee('verified and paid by Finance');
        $this->assertSame('0.00', $expense->fresh()->paid_amount);

        // Verified: the admin may pay from there too. HR never.
        $ready = $this->ready($this->staff[1]);
        $hr = User::withoutGlobalScopes()->findOrFail($this->staff[2]->id);
        DB::table('users')->where('id', $hr->id)->update(['role' => 'hr']);
        $this->payOldWay($hr->fresh(), $ready)->assertStatus(403);
        $this->as($this->admin)->getJson(route('expense.payments.batch.payable', ['user_id' => $ready->user_id]))->assertOk()->assertJsonFragment(['expense_number' => $ready->expense_number]);
        $this->payOldWay($this->admin, $ready, ['reference_number' => null])->assertStatus(422);
        $this->payOldWay($this->admin, $ready)->assertOk();
        $this->assertSame('settled', $this->review($ready)->status);
    }

    public function test_older_expenses_settlements_and_other_companies_keep_the_old_flow(): void
    {
        $old = $this->approved($this->staff[0]);
        FinanceReview::where('subject_id', $old->id)->where('subject_type', 'expense')->delete();
        DB::table('expenses')->where('id', $old->id)->update(['approved_at' => now()->subMonthNoOverflow()->startOfMonth()]);
        $this->payOldWay($this->admin, $old, ['reference_number' => null])->assertOk();
        $this->assertNull($this->review($old));

        $this->feature('finance_module', false);
        $off = $this->approved($this->staff[1]);
        $this->assertNull($this->review($off));
        $this->payOldWay($this->admin, $off)->assertOk();
        $waiting = $this->approved($this->staff[1], ['amount' => 700]);

        // Switched on later: the approved, unpaid one is picked up.
        $this->feature('finance_module', true);
        $settlement = $this->expense($this->staff[1], ['requirement_type' => 'settlement', 'status' => 'approved', 'approved_at' => now()]);
        $this->as($this->manager)->get(route('finance.expense.index'))->assertOk()->assertSee($waiting->expense_number);
        $this->assertSame('in_review', $this->review($waiting)->status);
        $this->assertNull($this->review($settlement));
        $this->assertNull($this->review($off));
    }

    public function test_second_person_and_own_expense(): void
    {
        $expense = $this->ready($this->staff[0]);
        $this->pay($this->manager, [$expense->id => 500])->assertStatus(422);
        app(FinanceSettings::class)->save($this->tenantId, now()->format('Y-m'), true);
        $this->pay($this->manager, [$expense->id => 500])->assertOk();

        $own = $this->approved($this->payer);
        $this->as($this->manager)->postJson(route('finance.expense.assign'), ['ids' => [$this->review($own)->id], 'user_id' => $this->payer->id])->assertStatus(422);
        $this->postJson(route('finance.expense.verify'), ['ids' => [$this->review($own)->id]])->assertOk();
        $this->pay($this->payer, [$own->id => 500])->assertStatus(422);
        $this->pay($this->admin, [$own->id => 500])->assertOk();
        $mine = $this->approved($this->manager);
        $this->as($this->manager)->postJson(route('finance.expense.verify'), ['ids' => [$this->review($mine)->id]])->assertStatus(422);
    }

    public function test_part_payment_then_the_rest_and_never_more(): void
    {
        $expense = $this->ready($this->staff[0]);
        $this->pay($this->payer, [$expense->id => 200])->assertOk();
        $this->assertSame(['approved', 'ready'], [$expense->fresh()->status, $this->review($expense)->status]);
        $this->pay($this->payer, [$expense->id => 301])->assertStatus(422);
        $key = ['idempotency_key' => uniqid('same')];
        $this->pay($this->payer, [$expense->id => 300], $key)->assertOk();
        $this->pay($this->payer, [$expense->id => 300], $key)->assertOk();
        $this->assertSame(['complete', '500.00'], [$expense->fresh()->status, $expense->fresh()->paid_amount]);
        $this->assertSame(['part_paid', 'paid'], FinanceEvent::where('finance_review_id', $this->review($expense)->id)->whereIn('action', ['part_paid', 'paid'])->orderBy('id')->pluck('action')->all());
    }

    public function test_hold_and_withdraw(): void
    {
        $expense = $this->approved($this->staff[0]);
        $id = $this->review($expense)->id;
        $this->as($this->manager)->postJson(route('finance.expense.hold'), ['ids' => [$id]])->assertStatus(422);
        $this->postJson(route('finance.expense.hold'), ['ids' => [$id], 'reason' => 'Bill is not readable'])->assertOk();
        $this->pay($this->payer, [$expense->id => 500])->assertStatus(422)->assertJsonFragment(['status' => false]);
        $this->as($this->admin)->get(route('expense.view-all', ['search' => $expense->expense_number]))->assertOk()->assertSee('Bill is not readable');
        $this->as($this->manager)->postJson(route('finance.expense.release'), ['ids' => [$id]])->assertOk();

        app(ExpenseService::class)->withdraw($this->staff[0], $expense->id, 'not needed');
        $this->assertSame('returned', $this->review($expense)->status);
        $this->as($this->manager)->get(route('finance.expense.show', $id))->assertNotFound();
    }

    public function test_voiding_sends_it_back_to_the_check(): void
    {
        $expense = $this->ready($this->staff[0]);
        $this->pay($this->payer, [$expense->id => 500])->assertOk();
        $batch = ExpensePaymentBatch::latest('id')->firstOrFail();

        $this->as($this->payer)->postJson(route('finance.expense-vouchers.void', $batch->id), ['reason' => 'wrong person'])->assertForbidden();
        $hr = $this->staff[2];
        DB::table('users')->where('id', $hr->id)->update(['role' => 'hr']);
        $this->as($hr->fresh())->postJson(route('expense.vouchers.void', $batch->id), ['reason' => 'hr tries'])->assertStatus(403);
        $this->assertSame('complete', $expense->fresh()->status);

        $this->as($this->manager)->postJson(route('finance.expense-vouchers.void', $batch->id), ['reason' => 'wrong account'])->assertOk();
        $this->assertSame(['approved', '0.00'], [$expense->fresh()->status, $expense->fresh()->paid_amount]);
        $this->assertSame(['in_review', null], [$this->review($expense)->status, $this->review($expense)->verified_by]);
        $this->pay($this->payer, [$expense->id => 500])->assertStatus(422);
    }

    public function test_direct_payment_only_by_manager_or_admin(): void
    {
        $data = fn ($user) => ['direct_user_id' => $user->id, 'expense_type' => $this->type->id, 'amount' => 900, 'payment_date' => now()->toDateString(),
            'payment_mode' => 'cash', 'idempotency_key' => uniqid('d')];
        $this->as($this->payer)->postJson(route('finance.expense.direct'), $data($this->staff[0]))->assertForbidden();
        $this->as($this->manager)->postJson(route('finance.expense.direct'), $data($this->manager))->assertStatus(422);
        $this->postJson(route('finance.expense.direct'), $data($this->staff[0]))->assertOk();
        $direct = Expense::where('is_direct_payment', 1)->latest('id')->firstOrFail();
        $this->assertSame(['complete', 'settled'], [$direct->status, $this->review($direct)->status]);

        $this->postJson(route('finance.expense-vouchers.void', ExpensePaymentBatch::latest('id')->value('id')), ['reason' => 'given by mistake'])->assertOk();
        $this->assertSame(['cancelled', 'returned'], [$direct->fresh()->status, $this->review($direct)->status]);
    }

    public function test_a_claim_with_several_lines(): void
    {
        $group = ExpenseGroup::create(['tenant_id' => $this->tenantId, 'user_id' => $this->staff[0]->id, 'requirement_type' => 'reimbursement']);
        $a = $this->approved($this->staff[0], ['expense_group_id' => $group->id]);
        $b = $this->approved($this->staff[0], ['expense_group_id' => $group->id, 'amount' => 300]);
        $claim = ['payment_type' => 'reimbursement', 'expense_group_id' => $group->id, 'payment_date' => now()->toDateString(), 'payment_mode' => 'cash'];
        $this->as($this->admin)->postJson(route('expense.payments.store'), $claim + ['amount' => 800])->assertStatus(409);

        // One line verified: only that line can be paid.
        $this->as($this->manager)->postJson(route('finance.expense.verify'), ['ids' => [$this->review($a)->id]])->assertOk();
        $this->as($this->admin)->postJson(route('expense.payments.store'), $claim + ['amount' => 800])->assertStatus(422);
        $this->postJson(route('expense.payments.store'), $claim + ['amount' => 500])->assertOk();
        $this->assertSame(['complete', 'approved'], [$a->fresh()->status, $b->fresh()->status]);
        $this->as($this->manager)->get(route('finance.expense.index', ['search' => $group->fresh()->group_number]))->assertOk()->assertSee($b->expense_number);
    }

    public function test_through_payroll_only_after_the_check(): void
    {
        $service = app(ExpenseReimbursementPayrollService::class);
        $expense = $this->approved($this->staff[0]);
        try {
            $service->sendToPayroll($this->admin, [$expense->id], '2031-03', fn () => true);
            $this->fail('must be verified first');
        } catch (ExpenseException $e) {
            $this->assertStringContainsString('not verified by Finance', $e->getMessage());
        }

        $this->as($this->manager)->postJson(route('finance.expense.verify'), ['ids' => [$this->review($expense)->id]])->assertOk();
        $service->sendToPayroll($this->admin, [$expense->id], '2031-03', fn () => true);
        $this->as($this->manager)->postJson(route('finance.expense.hold'), ['ids' => [$this->review($expense)->id], 'reason' => 'too late now'])->assertStatus(422);
        $this->as($this->payer)->get(route('finance.expense.pay'))->assertOk()->assertDontSee($expense->expense_number);
        $this->pay($this->payer, [$expense->id => 500])->assertStatus(422);

        $slip = MonthlyPayroll::findOrFail(DB::table('monthly_payrolls')->insertGetId([
            'tenant_id' => $this->tenantId, 'user_id' => $this->staff[0]->id, 'payroll_month' => '2031-03', 'processing_date' => '2031-03-31', 'payment_date' => '2031-04-01',
            'total_working_days' => 26, 'gross_earnings' => 50500, 'total_deductions' => 0, 'net_payable' => 50500, 'payment_status' => 'processed',
            'processed_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
        ExpensePayrollLink::where('expense_id', $expense->id)->update(['status' => 'linked', 'monthly_payroll_id' => $slip->id]);
        $service->onPayrollStatusChange($slip, 'processed', 'paid', $this->payer);
        $this->assertSame(['complete', 'settled'], [$expense->fresh()->status, $this->review($expense)->status]);

        // The salary payment is reversed: the check of the reimbursement still stands.
        $service->onPayrollStatusChange($slip, 'paid', 'processed', $this->manager);
        $this->assertSame(['approved', 'ready'], [$expense->fresh()->status, $this->review($expense)->status]);
        $service->onPayrollStatusChange($slip, 'processed', 'paid', $this->payer);
        $this->assertSame('settled', $this->review($expense)->status);
    }

    public function test_who_sees_what(): void
    {
        $expense = $this->approved($this->staff[0]);
        $id = $this->review($expense)->id;
        foreach ([$this->checker, $this->payer] as $user) {
            $this->as($user)->get(route('finance.expense.show', $id))->assertNotFound();
            $this->postJson(route('finance.expense.verify'), ['ids' => [$id]])->assertStatus(422);
        }
        $this->as($this->checker)->get(route('finance.expense.pay'))->assertRedirect(route('dashboard'));
        $this->as($this->staff[1])->get(route('finance.expense.index'))->assertRedirect(route('dashboard'));

        $other = (int) DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id');
        DB::table('finance_reviews')->where('id', $id)->update(['tenant_id' => $other]);
        $this->as($this->admin)->get(route('finance.expense.show', $id))->assertNotFound();
        $this->postJson(route('finance.expense.verify'), ['ids' => [$id]])->assertStatus(422);
    }
}
