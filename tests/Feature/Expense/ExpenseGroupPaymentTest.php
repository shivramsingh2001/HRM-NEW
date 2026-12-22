<?php

namespace Tests\Feature\Expense;

use App\Exceptions\ExpenseException;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpensePayment;
use App\Models\ExpenseType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserExpenseBalance;
use App\Services\Expense\ExpensePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Expense payments: a multi-line claim (GRP-…) is paid as ONE voucher, filled line by
 * line (ExpensePaymentService::recordGroup), and is ONE row on the payments page
 * (ExpensePaymentListService). Every change is rolled back (DatabaseTransactions).
 */
class ExpenseGroupPaymentTest extends TestCase
{
    use DatabaseTransactions;

    private int $tenantId;
    private User $hr;
    private User $alice;
    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantId = (int) DB::table('users')->where('status', '1')->where('role', 'employee')->whereNotNull('tenant_id')
            ->select('tenant_id')->groupBy('tenant_id')->havingRaw('count(*) >= 2')->orderByRaw('count(*) desc')->value('tenant_id');
        $hr = $this->tenantId ? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->whereIn('role', ['admin', 'hr'])->where('status', '1')->first() : null;
        $alice = $this->tenantId ? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', '1')->orderBy('id')->first() : null;
        $typeId = $this->tenantId ? ExpenseType::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('status', 1)->orderBy('id')->value('id') : null;
        if (! $hr || ! $alice || ! $typeId) {
            $this->markTestSkipped('fixture users / expense type missing in the dev DB');
        }
        [$this->hr, $this->alice, $this->typeId] = [$hr, $alice, (int) $typeId];
        app()->instance('current_tenant', Tenant::find($this->tenantId));

        UserExpenseBalance::updateOrCreate(['user_id' => $alice->id], ['tenant_id' => $this->tenantId, 'current_balance' => 0,
            'advance_balance' => 0, 'settlement_balance' => 0, 'reimbursement_balance' => 0]);
    }

    /** A claim with one approved line per amount (paid_amount per line optional). */
    private function claim(array $amounts, string $type = 'reimbursement', array $paid = [], array $status = []): ExpenseGroup
    {
        $group = ExpenseGroup::create(['tenant_id' => $this->tenantId, 'user_id' => $this->alice->id, 'created_by' => $this->alice->id,
            'requirement_type' => $type, 'items_count' => count($amounts), 'total_amount' => array_sum($amounts), 'description' => 'phpunit-claim']);
        foreach ($amounts as $i => $amount) {
            Expense::create(['tenant_id' => $this->tenantId, 'user_id' => $this->alice->id, 'expense_type' => $this->typeId,
                'amount' => $amount, 'paid_amount' => $paid[$i] ?? 0, 'date' => now()->subDay()->toDateString(),
                'requirement_type' => $type, 'status' => $status[$i] ?? 'approved', 'description' => 'phpunit-claim',
                'expense_group_id' => $group->id]);
        }

        return $group;
    }

    private function lines(ExpenseGroup $group)
    {
        return Expense::where('expense_group_id', $group->id)->orderBy('id')->get();
    }

    private function pay(ExpenseGroup $group, $amount, string $type = 'reimbursement', ?callable $can = null): array
    {
        return app(ExpensePaymentService::class)->recordGroup($this->hr, $type, $group->id,
            ['amount' => $amount, 'payment_date' => now()->toDateString(), 'payment_mode' => 'upi', 'reference_number' => 'UTR-GRP'],
            null, $can ?? fn () => true);
    }

    private function as(User $u): static
    {
        return $this->actingAs($u)->withSession(['tenant_id' => $this->tenantId]);
    }

    public function test_the_whole_claim_is_paid_as_one_voucher(): void
    {
        $group = $this->claim([300, 200, 500]);
        $r = $this->pay($group, 1000);

        $this->assertSame(3, $r['batch']->line_count);
        $this->assertEquals(1000.00, (float) $r['batch']->total_amount);
        $this->assertSame(3, ExpensePayment::where('batch_id', $r['batch']->id)->count());
        $this->assertSame(['complete', 'complete', 'complete'], $this->lines($group)->pluck('status')->all());
        $this->assertStringContainsString("{$group->fresh()->group_number} paid: ₹1,000.00 across 3 expenses", $r['message']);
        $this->assertEquals(1000.00, (float) UserExpenseBalance::where('user_id', $this->alice->id)->value('reimbursement_balance'));
    }

    public function test_a_smaller_amount_is_filled_line_by_line(): void
    {
        $group = $this->claim([300, 200, 500]);
        $r = $this->pay($group, 400);

        $lines = $this->lines($group);
        $this->assertSame([300.0, 100.0, 0.0], $lines->map(fn ($e) => (float) $e->paid_amount)->all());
        $this->assertSame(['complete', 'approved', 'approved'], $lines->pluck('status')->all());
        $this->assertSame(2, $r['batch']->line_count);

        // the next payment carries on where it stopped
        $this->pay($group, 600);
        $this->assertSame(['complete', 'complete', 'complete'], $this->lines($group)->pluck('status')->all());
    }

    public function test_only_what_is_still_owed_can_be_paid(): void
    {
        // line 1 partly paid already (a real payment), line 3 still pending (not payable)
        $group = $this->claim([300, 200, 500], 'reimbursement', [], [2 => 'pending']);
        app(ExpensePaymentService::class)->record($this->hr, 'reimbursement', ['expense_id' => $this->lines($group)[0]->id, 'amount' => 100,
            'payment_date' => now()->toDateString(), 'payment_mode' => 'cash'], null, fn () => true);
        $number = $group->fresh()->group_number;

        try {
            $this->pay($group, 401);
            $this->fail('more than owed must be refused');
        } catch (ExpenseException $e) {
            $this->assertSame("Amount is more than {$number} still owes (₹400.00).", $e->getMessage());
        }

        $this->pay($group, 400);
        $this->assertSame(['complete', 'complete', 'pending'], $this->lines($group)->pluck('status')->all());

        $this->expectExceptionMessage("Nothing is left to pay on {$number}.");
        $this->pay($group, 1);
    }

    public function test_advance_claims_and_permission(): void
    {
        $group = $this->claim([250, 250], 'advance');
        $this->pay($group, 500, 'advance');
        $this->assertEquals(500.00, (float) UserExpenseBalance::where('user_id', $this->alice->id)->value('current_balance'));

        $other = $this->claim([100]);
        $this->expectExceptionMessage('You are not authorized to pay this employee.');
        $this->pay($other, 100, 'reimbursement', fn () => false);
    }

    public function test_the_page_shows_a_claim_as_one_option_and_one_row(): void
    {
        $group = $this->claim([300, 200]);
        $number = $group->fresh()->group_number;
        $single = Expense::create(['tenant_id' => $this->tenantId, 'user_id' => $this->alice->id, 'expense_type' => $this->typeId,
            'amount' => 50, 'date' => now()->subDay()->toDateString(), 'requirement_type' => 'reimbursement', 'status' => 'approved',
            'description' => 'phpunit-single']);
        $lineIds = $this->lines($group)->pluck('id');

        // Add Payment modal: the claim is one option (g<id>), its lines are not offered one by one
        $html = $this->as($this->hr)->get(route('expense.payments.index'))->assertOk()->getContent();
        $this->assertStringContainsString('value="g'.$group->id.'"', $html);
        foreach ($lineIds as $id) {
            $this->assertStringNotContainsString('<option value="'.$id.'"', $html);
        }
        $this->assertStringContainsString('<option value="'.$single->id.'"', $html);
        $this->assertStringContainsString('<span class="rupee-icon">₹</span><span>Advance</span>', $html);
        $modal = substr($html, strpos($html, 'id="paymentModal"'), 6000);
        $this->assertStringNotContainsString('feather-dollar-sign', $modal);

        // pay through the form: one voucher, then the list has ONE row for the claim
        $this->as($this->hr)->postJson(route('expense.payments.store'), [
            'payment_type' => 'reimbursement', 'expense_group_id' => $group->id, 'amount' => 500,
            'payment_date' => now()->toDateString(), 'payment_mode' => 'cash', 'idempotency_key' => 'grp-'.uniqid(),
        ])->assertOk()->assertJson(['success' => true, 'data' => ['lines' => 2]]);

        // a later one-by-one payment of the same claim merges into the same row
        $group2 = $this->claim([100, 100]);
        $l2 = $this->lines($group2);
        app(ExpensePaymentService::class)->record($this->hr, 'reimbursement', ['expense_id' => $l2[0]->id, 'amount' => 100,
            'payment_date' => now()->subDays(2)->toDateString(), 'payment_mode' => 'cash'], null, fn () => true);
        app(ExpensePaymentService::class)->record($this->hr, 'reimbursement', ['expense_id' => $l2[1]->id, 'amount' => 100,
            'payment_date' => now()->toDateString(), 'payment_mode' => 'upi'], null, fn () => true);

        $rows = $this->as($this->hr)->get(route('expense.payments.index', ['search' => 'GRP-']))->assertOk()->viewData('payments');
        $row = collect($rows->items())->firstWhere('number', $number);
        $this->assertNotNull($row);
        $this->assertTrue($row->is_group);
        $this->assertSame(2, $row->expense_count);
        $this->assertEquals(500.00, $row->amount);
        $this->assertCount(2, $row->lines);
        $this->assertCount(1, $row->vouchers);

        $row2 = collect($rows->items())->firstWhere('number', $group2->fresh()->group_number);
        $this->assertSame(2, $row2->payment_count);
        $this->assertCount(2, $row2->vouchers);                 // paid one by one
        $this->assertSame(['cash', 'upi'], $row2->modes);
        $this->assertNotSame($row2->date_from, $row2->date_to);

        // search by the claim number finds exactly that claim's row
        $only = $this->as($this->hr)->get(route('expense.payments.index', ['search' => $number]))->viewData('payments');
        $this->assertSame([$number], collect($only->items())->pluck('number')->all());
    }
}
