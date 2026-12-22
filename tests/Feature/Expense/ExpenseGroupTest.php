<?php

namespace Tests\Feature\Expense;

use App\Exceptions\ExpenseException;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Expense;
use App\Models\ExpenseAttachment;
use App\Models\ExpenseGroup;
use App\Models\ExpenseType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserExpenseBalance;
use App\Services\Expense\ExpenseGroupService;
use App\Services\Expense\ExpenseService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Expense claims with several lines (GRP-…): every line is its own expense, saved together all
 * or nothing, each line checked like a single expense; Admin / HR claims are approved line by line.
 */
class ExpenseGroupTest extends TestCase
{
    use DatabaseTransactions;

    private int $tenantId;
    private User $hr;
    private User $alice;
    private ExpenseType $type;
    private ExpenseType $food;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantId = (int) DB::table('users')->where('status', '1')->where('role', 'employee')->whereNotNull('tenant_id')
            ->select('tenant_id')->groupBy('tenant_id')->havingRaw('count(*) >= 2')->orderByRaw('count(*) desc')->value('tenant_id');
        $hr = $this->tenantId ? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'hr')->where('status', '1')->first()
            ?? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'admin')->where('status', '1')->first() : null;
        $alice = $this->tenantId ? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', '1')->orderBy('id')->first() : null;
        if (! $hr || ! $alice) {
            $this->markTestSkipped('fixture users missing in the dev DB');
        }
        [$this->hr, $this->alice] = [$hr, $alice];

        app()->instance('current_tenant', Tenant::find($this->tenantId));
        Storage::fake('local');
        Storage::fake('private');

        $this->type = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-travel-' . uniqid(), 'status' => 1]);
        $this->food = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-food-' . uniqid(), 'status' => 1]);
        // The employee's own monthly limit (Employee 360) is not what these tests are about.
        $this->mock(\App\Services\RequestLimitService::class)->shouldReceive('expenseRefusal')->andReturnNull();
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('current_tenant');
        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    private function svc(): ExpenseGroupService
    {
        return app(ExpenseGroupService::class);
    }

    private function png(string $name = 'r.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='))->mimeType('image/png');
    }

    private function shared(string $type = 'reimbursement'): array
    {
        return ['requirement_type' => $type, 'project_id' => null, 'description' => 'phpunit-group'];
    }

    private function items(): array
    {
        $day = now()->subDay()->toDateString();

        return [
            ['expense_type' => $this->type->id, 'amount' => '1200.00', 'date' => $day, 'receipts' => [$this->png('a.png'), $this->png('b.png')]],
            ['expense_type' => $this->food->id, 'amount' => '450.50', 'date' => $day, 'receipts' => []],
        ];
    }

    private function as(User $u): static
    {
        return $this->actingAs($u)->withSession(['tenant_id' => $this->tenantId])->withHeaders(['Accept' => 'application/json']);
    }

    private function balance(User $u, float $current): void
    {
        DB::table('expense_transactions')->where('user_id', $u->id)->delete();
        UserExpenseBalance::updateOrCreate(['user_id' => $u->id], ['tenant_id' => $this->tenantId, 'current_balance' => $current,
            'advance_balance' => $current, 'settlement_balance' => 0, 'reimbursement_balance' => 0]);
    }

    // ---------------------------------------------------------------- service

    public function test_each_line_is_its_own_pending_expense_linked_to_one_claim(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());

        $this->assertMatchesRegularExpression('/^GRP-\d{6}$/', $group->group_number);
        $this->assertSame(2, $group->items_count);
        $this->assertSame('1650.50', (string) $group->total_amount);

        $lines = Expense::where('expense_group_id', $group->id)->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame([$this->type->id, $this->food->id], $lines->pluck('expense_type')->map(fn ($v) => (int) $v)->all());
        foreach ($lines as $line) {
            $this->assertSame(Expense::STATUS_PENDING, $line->status);
            $this->assertSame('reimbursement', $line->requirement_type);
            $this->assertSame('phpunit-group', $line->description);
            $this->assertMatchesRegularExpression('/^EXP-\d{6}$/', $line->expense_number);
        }
        $this->assertNotNull($lines[0]->file, 'first receipt of line 1 is its primary receipt');
        $this->assertSame(1, ExpenseAttachment::where('expense_id', $lines[0]->id)->count());
        $this->assertNull($lines[1]->file);
        $this->assertTrue($lines[0]->group->is($group));
        $this->assertDatabaseHas('audit_logs', ['action' => 'expenses.group_submitted', 'entity_type' => 'ExpenseGroup', 'entity_id' => $group->id]);
    }

    public function test_a_bad_line_saves_nothing_and_names_the_line_and_its_receipts_are_removed(): void
    {
        $this->food->update(['max_amount' => 100]); // line 2 (450.50) breaks the category limit
        $before = Expense::withTrashed()->count();
        $groupsBefore = ExpenseGroup::count();

        try {
            $this->svc()->submit($this->alice, $this->shared(), $this->items());
            $this->fail('expected the claim to be refused');
        } catch (ExpenseException $e) {
            $this->assertStringStartsWith('Expense 2:', $e->getMessage());
        }

        $this->assertSame($before, Expense::withTrashed()->count());
        $this->assertSame($groupsBefore, ExpenseGroup::count());
        $this->assertSame([], array_merge(Storage::disk('private')->allFiles(), Storage::disk('local')->allFiles()),
            'line 1 receipts must not be left behind');
    }

    public function test_size_limits(): void
    {
        $this->expectException(ExpenseException::class);
        $this->expectExceptionMessage('at most ' . ExpenseGroupService::MAX_ITEMS);
        $this->svc()->submit($this->alice, $this->shared(), array_fill(0, ExpenseGroupService::MAX_ITEMS + 1, $this->items()[1]));
    }

    public function test_single_line_approval_still_works_on_a_claim(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());
        [$first, $second] = $this->svc()->lineIds($group);

        app(ExpenseService::class)->decide($first, $this->hr, Expense::STATUS_CANCELLED, 'wrong bill');

        $this->assertSame(Expense::STATUS_CANCELLED, Expense::find($first)->status);
        $this->assertSame(Expense::STATUS_PENDING, Expense::find($second)->status);
    }

    public function test_on_behalf_claim_is_approved_line_by_line(): void
    {
        $result = $this->svc()->submitOnBehalf($this->hr, $this->alice, $this->shared(), $this->items());

        $this->assertSame($this->hr->id, (int) $result['group']->created_by);
        $this->assertCount(2, $result['expenses']);
        foreach (Expense::where('expense_group_id', $result['group']->id)->get() as $line) {
            $this->assertSame(Expense::STATUS_APPROVED, $line->status);
            $this->assertSame($this->hr->id, (int) $line->created_by);
            $this->assertSame($this->hr->id, (int) $line->approved_by);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'expenses.group_created_on_behalf', 'entity_id' => $result['group']->id]);
    }

    public function test_on_behalf_settlements_must_fit_the_advance_balance_together(): void
    {
        $this->balance($this->alice, 1500); // line 1 (1200) fits, line 2 (450.50) does not
        $before = Expense::withTrashed()->count();

        try {
            $this->svc()->submitOnBehalf($this->hr, $this->alice, $this->shared('settlement'), $this->items());
            $this->fail('expected the shortfall to be refused');
        } catch (InsufficientBalanceException $e) {
            $this->assertSame($before, Expense::withTrashed()->count(), 'nothing saved');
            $this->assertEquals(1500, (float) UserExpenseBalance::where('user_id', $this->alice->id)->value('current_balance'), 'balance untouched');
        }

        $result = $this->svc()->submitOnBehalf($this->hr, $this->alice, $this->shared('settlement'), $this->items(), coverShortfall: true);
        $this->assertCount(2, $result['expenses']);
    }

    // ---------------------------------------------------------------- phase 2: approve / reject all

    public function test_claim_status_is_worked_out_from_the_lines(): void
    {
        $this->assertSame('pending', ExpenseGroup::statusFrom(['pending', 'pending']));
        $this->assertSame('approved', ExpenseGroup::statusFrom(['approved', 'complete']));
        $this->assertSame('rejected', ExpenseGroup::statusFrom(['cancelled', 'cancelled']));
        $this->assertSame('partly_approved', ExpenseGroup::statusFrom(['approved', 'cancelled']));
        $this->assertSame('partly_approved', ExpenseGroup::statusFrom(['approved', 'pending']));
        $this->assertSame('partly_rejected', ExpenseGroup::statusFrom(['cancelled', 'pending']));
    }

    public function test_approve_all_decides_only_the_lines_still_pending(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());
        [$first, $second] = $this->svc()->lineIds($group);
        app(ExpenseService::class)->decide($first, $this->hr, Expense::STATUS_CANCELLED, 'wrong bill');

        $result = $this->svc()->decide($group->id, $this->hr, Expense::STATUS_APPROVED, 'ok');

        $this->assertCount(1, $result['expenses']);
        $this->assertSame(Expense::STATUS_CANCELLED, Expense::find($first)->status, 'already-decided line untouched');
        $this->assertSame(Expense::STATUS_APPROVED, Expense::find($second)->status);
        $this->assertSame('partly_approved', $group->fresh('expenses')->status());
        $this->assertDatabaseHas('audit_logs', ['action' => 'expenses.group_approved', 'entity_id' => $group->id]);

        $this->expectException(ExpenseException::class);
        $this->expectExceptionMessage('Nothing left to decide');
        $this->svc()->decide($group->id, $this->hr, Expense::STATUS_CANCELLED, 'late');
    }

    public function test_reject_all_with_one_reason(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());
        $this->svc()->decide($group->id, $this->hr, Expense::STATUS_CANCELLED, 'no receipts');

        $lines = Expense::where('expense_group_id', $group->id)->get();
        $this->assertSame(['cancelled', 'cancelled'], $lines->pluck('status')->all());
        $this->assertSame(['no receipts', 'no receipts'], $lines->pluck('rejection_reason')->all());
        $this->assertSame('rejected', $group->fresh('expenses')->status());
    }

    public function test_approve_all_is_all_or_nothing_on_the_advance_balance(): void
    {
        $this->balance($this->alice, 1500);
        $group = $this->svc()->submit($this->alice, $this->shared('settlement'), $this->items());

        try {
            $this->svc()->decide($group->id, $this->hr, Expense::STATUS_APPROVED, null);
            $this->fail('expected the shortfall to be refused');
        } catch (InsufficientBalanceException $e) {
            $this->assertSame(['pending', 'pending'], Expense::where('expense_group_id', $group->id)->orderBy('id')->pluck('status')->all());
            $this->assertEquals(1500, (float) UserExpenseBalance::where('user_id', $this->alice->id)->value('current_balance'));
        }
    }

    // ---------------------------------------------------------------- HTTP

    public function test_http_employee_claim_and_per_line_errors(): void
    {
        $day = now()->subDay()->toDateString();

        $this->as($this->alice)->post(route('expense.group.store'), [
            'requirement_type' => 'reimbursement',
            'items' => [
                ['expense_type' => $this->type->id, 'amount' => '100', 'date' => $day, 'files' => [$this->png()]],
                ['expense_type' => $this->food->id, 'amount' => '0', 'date' => $day],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.1.amount'])
            ->assertJsonPath('message', 'The Expense 2 amount must be greater than zero.');

        $this->as($this->alice)->post(route('expense.group.store'), [
            'requirement_type' => 'reimbursement',
            'description' => 'Delhi visit',
            'items' => [
                ['expense_type' => $this->type->id, 'amount' => '100', 'date' => $day, 'files' => [$this->png()]],
                ['expense_type' => $this->food->id, 'amount' => '50', 'date' => $day],
            ],
        ])->assertOk()->assertJsonPath('success', true);

        $group = ExpenseGroup::where('user_id', $this->alice->id)->latest('id')->first();
        $this->assertSame('150.00', (string) $group->total_amount);
        $this->assertSame(2, Expense::where('expense_group_id', $group->id)->where('status', 'pending')->count());

        // ONE in-app notification per recipient for the claim, none per line
        $lineIds = $this->svc()->lineIds($group);
        $this->assertSame(0, DB::table('notifications')->where('type', \App\Notifications\ExpenseSubmittedNotification::class)
            ->where(fn ($q) => $q->where('data', 'like', '%"expense_id":' . $lineIds[0] . ',%')->orWhere('data', 'like', '%"expense_id":' . $lineIds[1] . ',%'))->count());
        $perRecipient = DB::table('notifications')->where('type', \App\Notifications\ExpenseGroupNotification::class)
            ->where('data', 'like', '%' . $group->group_number . '%')->get()->groupBy('notifiable_id');
        foreach ($perRecipient as $rows) {
            $this->assertCount(1, $rows);
        }
    }

    public function test_http_approve_all_scope_and_one_notification_to_the_employee(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());

        // the employee can never decide their own claim
        $this->as($this->alice)->post(route('expense.group.decide', $group->id), ['status' => 'approved'])->assertStatus(403);
        $this->assertSame('pending', $group->fresh('expenses')->status());

        $this->as($this->hr)->post(route('expense.group.decide', $group->id), ['status' => 'approved', 'remarks' => 'ok'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('status', 'approved');

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->alice->id)
            ->where('type', \App\Notifications\ExpenseGroupNotification::class)->where('data', 'like', '%' . $group->group_number . '%')->count());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $this->alice->id)
            ->where('type', \App\Notifications\ExpenseStatusChangedNotification::class)->where('created_at', '>=', now()->subMinute())
            ->where('data', 'like', '%"expense_number":"' . Expense::find($this->svc()->lineIds($group)[1])->expense_number . '"%')->count());
    }

    public function test_my_expenses_page_has_the_claim_drawer_instead_of_the_old_modal(): void
    {
        $html = $this->as($this->alice)->get(route('expense.index'))->assertOk()->getContent();

        $this->assertStringContainsString('id="expenseClaimDrawer"', $html);
        $this->assertStringContainsString('data-bs-target="#expenseClaimDrawer"', $html);
        $this->assertStringContainsString('action="' . route('expense.group.store') . '"', $html);
        $this->assertStringContainsString('<template id="expenseClaimDrawerLine">', $html);
        $this->assertStringContainsString('data-max-items="' . ExpenseGroupService::MAX_ITEMS . '"', $html);
        $this->assertStringContainsString($this->type->name, $html, 'expense types are offered on each line');
        $this->assertStringNotContainsString('id="addexpenseModal"', $html);
        $this->assertStringNotContainsString('id="expenseClaimDrawer_user"', $html, 'no employee picker on the own-claim drawer');
        $this->assertStringContainsString('id="editexpenseModal"', $html, 'edit stays a single-expense modal');
    }

    // ---------------------------------------------------------------- phase 4: lists + admin drawer

    public function test_claim_lines_are_kept_together_under_their_first_position(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());
        [$a, $b] = $this->svc()->lineIds($group);
        $single = app(ExpenseService::class)->submit($this->alice, ['expense_type' => $this->type->id, 'amount' => '10',
            'date' => now()->subDay()->toDateString(), 'requirement_type' => 'reimbursement']);

        // list order: line b, the single expense, line a  →  b, a, single
        $page = Expense::with('group.expenses:id,expense_group_id,status')->whereIn('id', [$a, $b, $single->id])->get()
            ->sortBy(fn ($e) => array_search($e->id, [$b, $single->id, $a]))->values();
        $ordered = \App\Support\ExpenseClaimRows::order($page);

        $this->assertSame([$a, $b, $single->id], $ordered->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertTrue($ordered[0]->claim_first);
        $this->assertFalse($ordered[1]->claim_first);
        $this->assertSame('1 of 2', $ordered[0]->claim_pos);
        $this->assertSame('2 of 2', $ordered[1]->claim_pos);
        $this->assertNull($ordered[2]->claim_first);
    }

    public function test_my_list_groups_the_claim_and_view_all_shows_one_row_per_claim_with_details(): void
    {
        $group = $this->svc()->submit($this->alice, $this->shared(), $this->items());
        $lineIds = Expense::where('expense_group_id', $group->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $mine = $this->as($this->alice)->get(route('expense.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($mine, 'data-claim-row="' . $group->id . '"'));
        $this->assertStringContainsString($group->group_number . ' · 1 of 2', $mine);
        $this->assertStringNotContainsString('openClaimModal(' . $group->id, $mine, 'employees cannot decide');

        // View all: the claim is ONE ordinary row (GRP code, total, both types) — its lines are not
        // listed — with an eye icon whose details carry every line, and Approve all / Reject all.
        $all = $this->as($this->hr)->get(route('expense.view-all', ['user_id' => $this->alice->id]))->assertOk()->getContent();
        $this->assertSame(0, substr_count($all, 'data-claim-row="'), 'no blue claim header row');
        $this->assertSame(1, substr_count($all, '<tr class="team-claim" data-claim="' . $group->id . '"'));
        $this->assertSame(1, substr_count($all, 'class="action-btn view-expense-details"'), 'one row → one eye icon');
        $this->assertStringContainsString('₹1,650.50', $all, 'claim total (1200 + 450.50)');
        $this->assertStringContainsString('value="' . implode(',', $lineIds) . '"', $all, 'bulk box selects all pending lines');
        $this->assertStringContainsString('openClaimModal(' . $group->id . ", 'approved'", $all);
        $this->assertStringNotContainsString('openStatusModal(' . $lineIds[0] . ',', $all, 'lines are not separate rows');

        $details = \App\Support\ExpenseDetails::forClaim($group->fresh(['expenses.expenseType.parent', 'expenses.attachments', 'expenses.payments', 'user', 'project']));
        $this->assertSame('claim', $details['kind']);
        $this->assertSame($group->group_number, $details['code']);
        $this->assertCount(2, $details['lines']);
        $this->assertSame(['count' => 2, 'claimed' => '₹1,650.50', 'paid' => '₹0.00', 'balance' => '₹1,650.50'], $details['totals']);
        $this->assertStringContainsString('"kind":"claim"', html_entity_decode($all));
        $this->assertStringContainsString('id="expenseDetailsDrawer"', $all);
        $this->assertStringContainsString('id="expenseOnBehalfDrawer"', $all);
        $this->assertStringContainsString('id="expenseOnBehalfDrawer_user"', $all, 'employee picker');
        $this->assertStringContainsString('action="' . route('expense.group.on-behalf') . '"', $all);
        $this->assertStringNotContainsString('id="onBehalfExpenseModal"', $all, 'old single on-behalf modal replaced');
    }

    public function test_http_on_behalf_is_admin_hr_only(): void
    {
        $payload = ['user_id' => $this->alice->id, 'requirement_type' => 'reimbursement',
            'items' => [['expense_type' => $this->type->id, 'amount' => '100', 'date' => now()->subDay()->toDateString()]]];

        $this->as($this->alice)->post(route('expense.group.on-behalf'), $payload)->assertForbidden();

        $this->as($this->hr)->post(route('expense.group.on-behalf'), $payload)->assertOk()->assertJsonPath('success', true);
        $this->assertSame(Expense::STATUS_APPROVED, Expense::where('user_id', $this->alice->id)->whereNotNull('expense_group_id')->latest('id')->value('status'));
    }
}
