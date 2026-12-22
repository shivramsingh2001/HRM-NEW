<?php

namespace Tests\Feature\Expense;

use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpenseType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Mobile API for multi-line claims (GRP-…), opt-in so the app in production is unaffected:
 *   ?group=1 on GET /api/view-expense and /api/view-team-expense, GET /api/expense-details,
 *   POST /api/team/expense-claim-decide. Rolled back via DatabaseTransactions.
 */
class ExpenseApiClaimTest extends TestCase
{
    use DatabaseTransactions;

    private int $tenantId;
    private User $employee;
    private User $other;
    private User $approver;
    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantId = (int) DB::table('users')->where('status', '1')->where('role', 'employee')->whereNotNull('tenant_id')
            ->select('tenant_id')->groupBy('tenant_id')->havingRaw('count(*) >= 2')->orderByRaw('count(*) desc')->value('tenant_id');
        $emps = $this->tenantId ? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', '1')->orderBy('id')->limit(2)->get() : collect();
        $approver = $this->tenantId ? User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->whereIn('role', ['admin', 'hr'])->where('status', '1')->first() : null;
        $typeId = $this->tenantId ? ExpenseType::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('status', 1)->whereNull('parent_id')
            ->whereDoesntHave('children')->orderBy('id')->value('id') : null;
        if ($emps->count() < 2 || ! $approver || ! $typeId) {
            $this->markTestSkipped('fixture users / expense type missing in the dev DB');
        }
        [$this->employee, $this->other, $this->approver, $this->typeId] = [$emps[0], $emps[1], $approver, (int) $typeId];
        app()->instance('current_tenant', Tenant::find($this->tenantId));
    }

    private function headersFor(User $user): array
    {
        $headers = ['Authorization' => 'Bearer '.auth('api')->login($user), 'Accept' => 'application/json'];
        if ($user->last_login_token !== null) {
            $headers['Device-Token'] = $user->last_login_token;
        }

        return $headers;
    }

    private function expense(array $o = []): Expense
    {
        return Expense::create($o + ['tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'expense_type' => $this->typeId,
            'amount' => 100, 'date' => now()->subDay()->toDateString(), 'requirement_type' => 'reimbursement', 'status' => 'pending',
            'description' => 'phpunit-api-claim']);
    }

    private function claim(array $amounts = [120, 80, 50]): ExpenseGroup
    {
        $group = ExpenseGroup::create(['tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'created_by' => $this->employee->id,
            'requirement_type' => 'reimbursement', 'items_count' => count($amounts), 'total_amount' => array_sum($amounts),
            'description' => 'phpunit-api-claim']);
        foreach ($amounts as $i => $amount) {
            $this->expense(['amount' => $amount, 'expense_group_id' => $group->id, 'date' => now()->subDays(3 - $i)->toDateString()]);
        }

        return $group->fresh();
    }

    public function test_without_the_flag_the_lists_are_unchanged(): void
    {
        $group = $this->claim();
        $ids = Expense::where('expense_group_id', $group->id)->pluck('id')->all();

        foreach ([[$this->employee, '/api/view-expense'], [$this->approver, '/api/view-team-expense']] as [$user, $url]) {
            $rows = collect($this->withHeaders($this->headersFor($user))->getJson($url)->assertOk()->assertJsonPath('success', true)->json('data.expenses'));
            $mine = $rows->whereIn('id', $ids);
            $this->assertCount(3, $mine, "$url lists every line on its own, as before");
            foreach ($rows as $row) {
                $this->assertArrayNotHasKey('kind', $row);
                $this->assertArrayNotHasKey('expense_group_id', $row);
                $this->assertArrayNotHasKey('group_number', $row);
            }
        }
    }

    public function test_with_the_flag_a_claim_is_one_item_with_its_lines(): void
    {
        $group = $this->claim();
        $single = $this->expense(['amount' => 42]);
        Expense::where('expense_group_id', $group->id)->orderBy('id')->first()->update(['status' => 'approved']);

        $plain = $this->withHeaders($this->headersFor($this->employee))->getJson('/api/view-expense')->json('data');
        $res = $this->withHeaders($this->headersFor($this->employee))->getJson('/api/view-expense?group=1')->assertOk()->json('data');

        $items = collect($res['expenses']);
        $claim = $items->firstWhere('group_id', $group->id);
        $this->assertSame('claim', $claim['kind']);
        $this->assertSame($group->group_number, $claim['group_number']);
        $this->assertSame(3, $claim['items_count']);
        $this->assertSame('250.00', $claim['total_amount']);
        $this->assertSame('partly_approved', $claim['status']);
        $this->assertSame('Partly approved', $claim['status_label']);
        $this->assertSame(now()->subDays(3)->toDateString(), $claim['date_from']);
        $this->assertSame(now()->subDays(1)->toDateString(), $claim['date_to']);
        $lineIds = Expense::where('expense_group_id', $group->id)->orderBy('id')->pluck('id')->all();
        $this->assertSame($lineIds, array_column($claim['lines'], 'id'), 'lines in the order they were entered');
        $this->assertSame(array_slice($lineIds, 1), $claim['pending_ids']);
        $this->assertSame('phpunit-api-claim', $claim['description']);

        // the lines are not listed again, a single expense keeps its fields + kind=single
        $this->assertSame(0, $items->whereIn('id', $lineIds)->count());
        $row = $items->firstWhere('id', $single->id);
        $this->assertSame('single', $row['kind']);
        $old = collect($plain['expenses'])->firstWhere('id', $single->id);
        $this->assertSame($old, array_diff_key($row, ['kind' => 1]));

        // statistics / balance stay per expense line
        $this->assertSame($plain['statistics'], $res['statistics']);
        $this->assertSame($plain['balance'], $res['balance']);
        $this->assertSame(count($plain['expenses']) - 2, count($res['expenses']));
    }

    public function test_the_team_list_groups_claims_and_carries_the_employee(): void
    {
        $group = $this->claim();
        $res = $this->withHeaders($this->headersFor($this->approver))->getJson('/api/view-team-expense?group=1')->assertOk();
        $claim = collect($res->json('data.expenses'))->firstWhere('group_id', $group->id);

        $this->assertSame('claim', $claim['kind']);
        $this->assertSame($this->employee->name, $claim['employee_name']);
        $this->assertSame($this->employee->employee_id, $claim['employee_id']);
        $this->assertCount(3, $claim['pending_ids']);
        $this->assertArrayHasKey('team_members', $res->json('data'));
    }

    public function test_details_of_a_claim_and_of_a_single_expense(): void
    {
        $group = $this->claim();
        $lineIds = Expense::where('expense_group_id', $group->id)->orderBy('id')->pluck('id')->all();

        $data = $this->withHeaders($this->headersFor($this->employee))->getJson('/api/expense-details?group_id='.$group->id)
            ->assertOk()->assertJsonPath('success', true)->json('data');
        $this->assertSame('claim', $data['kind']);
        $this->assertSame($group->group_number, $data['code']);
        $this->assertSame($group->id, $data['group_id']);
        $this->assertSame('pending', $data['status_key']);
        $this->assertSame($lineIds, $data['pending_ids']);
        $this->assertSame(3, $data['totals']['count']);
        $this->assertSame($lineIds, array_column($data['lines'], 'id'));
        $this->assertSame(['120.00', '80.00', '50.00'], array_column($data['lines'], 'amount_value'));
        $this->assertSame('pending', $data['lines'][0]['status_key']);

        // HR (company scope) may open it too
        $this->withHeaders($this->headersFor($this->approver))->getJson('/api/expense-details?group_id='.$group->id)->assertJsonPath('success', true);

        $single = $this->expense(['amount' => 42]);
        $one = $this->withHeaders($this->headersFor($this->employee))->getJson('/api/expense-details?id='.$single->id)->json('data');
        $this->assertSame('single', $one['kind']);
        $this->assertSame($single->id, $one['id']);
        $this->assertNull($one['group_id']);
        $this->assertSame([$single->id], $one['pending_ids']);
        $this->assertSame('42.00', $one['lines'][0]['amount_value']);
    }

    public function test_details_refuses_strangers_and_bad_input(): void
    {
        $group = $this->claim();
        $this->withHeaders($this->headersFor($this->other))->getJson('/api/expense-details?group_id='.$group->id)
            ->assertOk()->assertJson(['success' => false, 'message' => 'You are not authorized to view this expense.']);
        $this->withHeaders($this->headersFor($this->employee))->getJson('/api/expense-details')
            ->assertOk()->assertJson(['success' => false, 'message' => 'Send id or group_id.']);
        $this->withHeaders($this->headersFor($this->employee))->getJson('/api/expense-details?group_id=999999999')
            ->assertOk()->assertJson(['success' => false, 'message' => 'Expense not found.']);
    }

    public function test_approve_all_and_reject_all_on_a_claim(): void
    {
        $group = $this->claim();
        $lines = Expense::where('expense_group_id', $group->id)->orderBy('id')->get();
        $lines[0]->update(['status' => 'cancelled']);          // already rejected one by one: left alone

        // the employee may not decide their own claim; validation keeps the legacy envelope
        $this->withHeaders($this->headersFor($this->employee))->postJson('/api/team/expense-claim-decide', ['group_id' => $group->id, 'status' => 'approved'])
            ->assertOk()->assertJsonPath('success', false);
        $this->withHeaders($this->headersFor($this->approver))->postJson('/api/team/expense-claim-decide', ['status' => 'approved'])
            ->assertOk()->assertJsonPath('success', false);

        $res = $this->withHeaders($this->headersFor($this->approver))->postJson('/api/team/expense-claim-decide',
            ['group_id' => $group->id, 'status' => 'approved', 'remarks' => 'ok'])->assertOk()->assertJsonPath('success', true);
        $this->assertSame([$lines[1]->id, $lines[2]->id], $res->json('data.decided_ids'));
        $this->assertSame([], $res->json('data.pending_ids'));
        $this->assertSame('partly_approved', $res->json('data.status'));
        $this->assertStringContainsString("Claim {$group->group_number}: 2 expenses approved.", $res->json('message'));
        $this->assertSame(['cancelled', 'approved', 'approved'], Expense::where('expense_group_id', $group->id)->orderBy('id')->pluck('status')->all());

        $this->withHeaders($this->headersFor($this->approver))->postJson('/api/team/expense-claim-decide', ['group_id' => $group->id, 'status' => 'cancelled'])
            ->assertOk()->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Nothing left to decide — every expense in this claim has already been processed.');

        $other = $this->claim([10]);
        $this->withHeaders($this->headersFor($this->approver))->postJson('/api/team/expense-claim-decide',
            ['group_id' => $other->id, 'status' => 'cancelled', 'remarks' => 'no'])->assertJsonPath('success', true)->assertJsonPath('data.status', 'rejected');
    }
}
