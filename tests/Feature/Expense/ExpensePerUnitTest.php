<?php

namespace Tests\Feature\Expense;

use App\Exceptions\ExpenseException;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpenseType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Expense\ExpenseGroupService;
use App\Services\Expense\ExpenseService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Per-unit expense pricing (2026-12-21): Travel › Car at ₹12/km — the employee enters km and the
 * server works out the amount from the category's rate, storing km / unit / rate on the claim.
 * A type that has active sub-types must be claimed through one of them.
 */
class ExpensePerUnitTest extends TestCase
{
    use DatabaseTransactions;

    private int $tenantId;
    private User $alice;
    private ExpenseType $travel;
    private ExpenseType $car;
    private ExpenseType $bus;

    protected function setUp(): void
    {
        parent::setUp();

        $alice = User::withoutGlobalScopes()->where('role', 'employee')->where('status', '1')->whereNotNull('tenant_id')->orderBy('id')->first();
        if (! $alice) {
            $this->markTestSkipped('no active employee in the dev DB');
        }
        $this->alice = $alice;
        $this->tenantId = (int) $alice->tenant_id;
        app()->instance('current_tenant', Tenant::find($this->tenantId));
        $this->actingAs($alice);

        $this->travel = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-travel-' . uniqid(), 'status' => 1]);
        $this->car = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-car-' . uniqid(), 'status' => 1, 'parent_id' => $this->travel->id,
            'claim_mode' => ExpenseType::MODE_PER_UNIT, 'unit_label' => 'km', 'rate_per_unit' => 12]);
        $this->bus = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-bus-' . uniqid(), 'status' => 1, 'parent_id' => $this->travel->id]);

        // The employee's own monthly limit (Employee 360) is not what these tests are about.
        $this->mock(\App\Services\RequestLimitService::class)->shouldReceive('expenseRefusal')->andReturnNull();
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('current_tenant');
        parent::tearDown();
    }

    private function data(ExpenseType $type, array $o = []): array
    {
        return $o + ['expense_type' => $type->id, 'amount' => null, 'date' => now()->subDay()->toDateString(),
            'requirement_type' => 'reimbursement', 'description' => 'phpunit-per-unit'];
    }

    private function submit(ExpenseType $type, array $o = []): Expense
    {
        return app(ExpenseService::class)->submit($this->alice, $this->data($type, $o));
    }

    private function assertRefused(string $message, callable $fn): void
    {
        try {
            $fn();
            $this->fail('expected an ExpenseException: ' . $message);
        } catch (ExpenseException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_model_helpers(): void
    {
        $this->assertTrue($this->car->isPerUnit());
        $this->assertSame('km', $this->car->unit());
        $this->assertSame('₹12.00 / km', $this->car->rateLabel());
        $this->assertFalse($this->bus->fresh()->isPerUnit());
        $this->assertNull($this->bus->fresh()->unit());
    }

    public function test_per_km_amount_is_km_times_rate_and_ignores_the_sent_amount(): void
    {
        $e = $this->submit($this->car, ['quantity' => '120.5', 'amount' => '1']);

        $this->assertSame('1446.00', (string) $e->fresh()->amount);
        $this->assertSame('120.50', (string) $e->fresh()->quantity);
        $this->assertSame('km', $e->fresh()->unit_label);
        $this->assertSame('12.00', (string) $e->fresh()->unit_rate);
    }

    public function test_rate_change_later_does_not_touch_an_old_claim(): void
    {
        $e = $this->submit($this->car, ['quantity' => 100]);
        $this->car->update(['rate_per_unit' => 15]);

        $this->assertSame('1200.00', (string) $e->fresh()->amount);
        $this->assertSame('12.00', (string) $e->fresh()->unit_rate);
        $this->assertSame('1500.00', (string) $this->submit($this->car, ['quantity' => 100])->fresh()->amount);
    }

    public function test_per_km_needs_km_and_a_rate(): void
    {
        $this->assertRefused('Enter the km', fn () => $this->submit($this->car, ['amount' => '500']));
        $this->assertRefused('Enter the km', fn () => $this->submit($this->car, ['quantity' => 0]));

        $this->car->update(['rate_per_unit' => null]);
        $this->assertRefused('rate per km', fn () => $this->submit($this->car, ['quantity' => 10]));
    }

    public function test_typed_amount_type_keeps_the_amount_and_clears_km(): void
    {
        $e = $this->submit($this->bus, ['amount' => '250.00', 'quantity' => 30]);

        $this->assertSame('250.00', (string) $e->fresh()->amount);
        $this->assertNull($e->fresh()->quantity);
        $this->assertNull($e->fresh()->unit_rate);

        $this->assertRefused('Enter the amount', fn () => $this->submit($this->bus, ['quantity' => 30]));
    }

    public function test_a_type_with_active_sub_types_cannot_be_claimed_directly(): void
    {
        $this->assertRefused('Choose a sub type of ' . $this->travel->name, fn () => $this->submit($this->travel, ['amount' => '100']));

        // Once its sub-types are inactive, the parent works on its own again.
        ExpenseType::whereIn('id', [$this->car->id, $this->bus->id])->update(['status' => 0]);
        $this->assertSame('100.00', (string) $this->submit($this->travel, ['amount' => '100'])->fresh()->amount);
    }

    public function test_max_per_claim_applies_to_the_calculated_amount(): void
    {
        $this->car->update(['max_amount' => 1000]);
        $this->assertRefused('limit', fn () => $this->submit($this->car, ['quantity' => 100]));   // 100 × 12 = 1200
        $this->assertSame('960.00', (string) $this->submit($this->car, ['quantity' => 80])->fresh()->amount);
    }

    public function test_edit_re_prices_the_claim(): void
    {
        $e = $this->submit($this->car, ['quantity' => 10]);
        app(ExpenseService::class)->update($this->alice, (int) $e->id, $this->data($this->car, ['quantity' => 25]));

        $this->assertSame('300.00', (string) $e->fresh()->amount);
        $this->assertSame('25.00', (string) $e->fresh()->quantity);

        app(ExpenseService::class)->update($this->alice, (int) $e->id, $this->data($this->bus, ['amount' => '90']));
        $this->assertSame('90.00', (string) $e->fresh()->amount);
        $this->assertNull($e->fresh()->quantity);
    }

    public function test_multi_line_claim_total_uses_the_priced_lines(): void
    {
        $day = now()->subDay()->toDateString();
        $group = app(ExpenseGroupService::class)->submit($this->alice, ['requirement_type' => 'reimbursement', 'description' => 'phpunit-per-unit'], [
            ['expense_type' => $this->car->id, 'amount' => null, 'quantity' => 50, 'date' => $day, 'receipts' => []],
            ['expense_type' => $this->bus->id, 'amount' => '80', 'quantity' => null, 'date' => $day, 'receipts' => []],
        ]);

        $this->assertSame('680.00', (string) $group->fresh()->total_amount);  // 50 × 12 + 80
        $lines = Expense::where('expense_group_id', $group->id)->orderBy('id')->get();
        $this->assertSame(['600.00', '80.00'], $lines->map(fn ($l) => (string) $l->amount)->all());
        $this->assertSame('50.00', (string) $lines[0]->quantity);
    }

    public function test_multi_line_refusal_names_the_line(): void
    {
        $day = now()->subDay()->toDateString();
        $this->assertRefused('Expense 2: Choose a sub type', fn () => app(ExpenseGroupService::class)->submit($this->alice, ['requirement_type' => 'reimbursement'], [
            ['expense_type' => $this->bus->id, 'amount' => '80', 'date' => $day, 'receipts' => []],
            ['expense_type' => $this->travel->id, 'amount' => '80', 'date' => $day, 'receipts' => []],
        ]));
        $this->assertSame(0, ExpenseGroup::where('user_id', $this->alice->id)->where('description', 'phpunit-per-unit')->count());
    }

    public function test_web_claim_accepts_km_without_an_amount(): void
    {
        $res = $this->actingAs($this->alice)->withSession(['tenant_id' => $this->tenantId])->withHeaders(['Accept' => 'application/json'])
            ->post(route('expense.group.store'), [
                'requirement_type' => 'reimbursement', 'description' => 'phpunit-per-unit',
                'items' => [['expense_type' => $this->car->id, 'quantity' => '42', 'date' => now()->subDay()->toDateString()]],
            ]);
        if ($res->status() === 403) {
            $this->markTestSkipped('expense module off for this company');
        }
        $res->assertOk();
        $this->assertSame('504.00', (string) Expense::where('user_id', $this->alice->id)->where('expense_type', $this->car->id)->latest('id')->value('amount'));

        // Neither km nor amount → a validation error on that line.
        $this->actingAs($this->alice)->withSession(['tenant_id' => $this->tenantId])->withHeaders(['Accept' => 'application/json'])
            ->post(route('expense.group.store'), [
                'requirement_type' => 'reimbursement',
                'items' => [['expense_type' => $this->car->id, 'date' => now()->subDay()->toDateString()]],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.amount');
    }

    // ------------------------------------------------------------- drawer (phase 3)

    /** The drawer's line template: the main-type select, plus the type tree handed to its script. */
    private function drawer(string $html, string $drawerId): array
    {
        $this->assertMatchesRegularExpression('/<template id="' . $drawerId . 'Line">/', $html);
        preg_match('/<template id="' . $drawerId . 'Line">(.*?)<\/template>/s', $html, $tpl);
        preg_match('/id="' . $drawerId . 'Form"[^>]*data-types="([^"]*)"/s', $html, $types);
        $this->assertNotEmpty($types, 'data-types missing');

        return [$tpl[1] ?? '', collect(json_decode(html_entity_decode($types[1], ENT_QUOTES), true))];
    }

    private function assertCascade(string $template, \Illuminate\Support\Collection $tree): void
    {
        // Main select: Travel yes, its sub types no; the value sent is the hidden expense_type.
        preg_match('/<select class="[^"]*ecd-main-type"[^>]*>(.*?)<\/select>/s', $template, $main);
        $this->assertStringContainsString('value="' . $this->travel->id . '"', $main[1]);
        $this->assertStringNotContainsString('value="' . $this->car->id . '"', $main[1]);
        $this->assertStringContainsString('data-name="expense_type"', $template);
        $this->assertStringContainsString('ecd-sub-col d-none', $template);
        $this->assertStringContainsString('data-name="quantity"', $template);

        $travel = $tree->firstWhere('id', $this->travel->id);
        $this->assertNotNull($travel);
        $car = collect($travel['subs'])->firstWhere('id', $this->car->id);
        $this->assertEquals(['id' => $this->car->id, 'name' => $this->car->name, 'mode' => 'per_unit', 'unit' => 'km', 'rate' => 12.0], $car);
        $this->assertSame('amount', collect($travel['subs'])->firstWhere('id', $this->bus->id)['mode']);
        $this->assertNull($tree->firstWhere('id', $this->car->id), 'a sub type is not a main type');
    }

    public function test_my_expenses_drawer_has_type_then_sub_type_and_km(): void
    {
        $res = $this->actingAs($this->alice)->withSession(['tenant_id' => $this->tenantId])->get(route('expense.index'));
        if ($res->status() === 403) {
            $this->markTestSkipped('expense module off for this company');
        }
        [$template, $tree] = $this->drawer($res->assertOk()->getContent(), 'expenseClaimDrawer');
        $this->assertCascade($template, $tree);
    }

    public function test_add_expense_for_an_employee_drawer_has_the_same_cascade(): void
    {
        $hr = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->whereIn('role', ['hr', 'admin'])->where('status', '1')->first();
        if (! $hr) {
            $this->markTestSkipped('no HR / admin in this company');
        }
        $res = $this->actingAs($hr)->withSession(['tenant_id' => $this->tenantId])->get(route('expense.view-all'));
        if ($res->status() === 403) {
            $this->markTestSkipped('HR cannot open View All here');
        }
        [$template, $tree] = $this->drawer($res->assertOk()->getContent(), 'expenseOnBehalfDrawer');
        $this->assertCascade($template, $tree);
    }

    public function test_inactive_sub_types_leave_the_main_type_claimable_in_the_drawer(): void
    {
        ExpenseType::whereIn('id', [$this->car->id, $this->bus->id])->update(['status' => 0]);
        [, $tree] = $this->drawer($this->actingAs($this->alice)->withSession(['tenant_id' => $this->tenantId])->get(route('expense.index'))->assertOk()->getContent(), 'expenseClaimDrawer');

        $this->assertSame([], $tree->firstWhere('id', $this->travel->id)['subs']);
    }

    public function test_on_behalf_web_claim_prices_km(): void
    {
        $hr = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->whereIn('role', ['hr', 'admin'])->where('status', '1')->first();
        if (! $hr) {
            $this->markTestSkipped('no HR / admin in this company');
        }
        $res = $this->actingAs($hr)->withSession(['tenant_id' => $this->tenantId])->withHeaders(['Accept' => 'application/json'])
            ->post(route('expense.group.on-behalf'), [
                'user_id' => $this->alice->id, 'requirement_type' => 'reimbursement', 'description' => 'phpunit-per-unit',
                'items' => [
                    ['expense_type' => $this->car->id, 'quantity' => '10', 'amount' => '1', 'date' => now()->subDay()->toDateString()],
                    ['expense_type' => $this->bus->id, 'amount' => '55', 'date' => now()->subDay()->toDateString()],
                ],
            ]);
        if ($res->status() === 403) {
            $this->markTestSkipped('HR cannot raise on behalf here');
        }
        $res->assertOk();
        $amounts = Expense::where('user_id', $this->alice->id)->where('description', 'phpunit-per-unit')->orderBy('id')->pluck('amount')->map(fn ($a) => (string) $a)->all();
        $this->assertSame(['120.00', '55.00'], $amounts);
    }

    // ------------------------------------------------------------- showing it (phase 4)

    private function web(): static
    {
        return $this->actingAs($this->alice)->withSession(['tenant_id' => $this->tenantId]);
    }

    /** Mirrors what CheckSingleDeviceLogin expects for this user. */
    private function api(): array
    {
        $h = ['Authorization' => 'Bearer ' . auth('api')->login($this->alice), 'Accept' => 'application/json'];
        if ($this->alice->last_login_token !== null) {
            $h['Device-Token'] = $this->alice->last_login_token;
        }

        return $h;
    }

    public function test_expense_type_label_and_km_summary(): void
    {
        $e = $this->submit($this->car, ['quantity' => '120.5'])->fresh()->load('expenseType.parent');
        $this->assertSame($this->travel->name . ' › ' . $this->car->name, $e->typeLabel());
        $this->assertSame('120.5 km × ₹12.00', $e->unitSummary());
        $this->assertNull($this->submit($this->bus, ['amount' => '40'])->fresh()->unitSummary());
    }

    public function test_my_expenses_list_shows_full_type_and_km_and_edit_form_supports_km(): void
    {
        $e = $this->submit($this->car, ['quantity' => 30]);
        $res = $this->web()->get(route('expense.index', ['search' => 'phpunit-per-unit'])); // My Expenses search: description / project / type
        if ($res->status() === 403) {
            $this->markTestSkipped('expense module off for this company');
        }
        $html = $res->assertOk()->getContent();

        $this->assertStringContainsString(e($this->travel->name . ' › ' . $this->car->name), $html);
        $this->assertStringContainsString('30 km × ₹12.00', $html);
        $this->assertStringContainsString('data-quantity="30.00"', $html);
        $this->assertStringContainsString('id="edit_quantity"', $html);
        // In the edit form the parent cannot be picked (it has sub types); Car carries its rate.
        $this->assertMatchesRegularExpression('/value="' . $this->travel->id . '"[^>]*disabled[^>]*>[^<]*\(choose a sub type\)/s', $html);
        $this->assertMatchesRegularExpression('/value="' . $this->car->id . '"[^>]*data-mode="per_unit"[^>]*data-unit="km" data-rate="12.00"/s', $html);
    }

    public function test_edit_with_km_through_the_web_form(): void
    {
        $e = $this->submit($this->car, ['quantity' => 10]);
        $res = $this->web()->withHeaders(['Accept' => 'application/json'])->post(route('expense.update', $e->id), [
            'expense_type' => $this->car->id, 'quantity' => '15', 'amount' => '1', 'date' => now()->subDay()->toDateString(),
            'requirement_type' => 'reimbursement', 'description' => 'phpunit-per-unit',
        ]);
        if ($res->status() === 403) {
            $this->markTestSkipped('expense module off for this company');
        }
        $res->assertOk();
        $this->assertSame('180.00', (string) $e->fresh()->amount);
    }

    public function test_view_all_shows_full_type_and_km(): void
    {
        $hr = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->whereIn('role', ['hr', 'admin'])->where('status', '1')->first();
        if (! $hr) {
            $this->markTestSkipped('no HR / admin in this company');
        }
        $e = $this->submit($this->car, ['quantity' => 7]);
        $res = $this->actingAs($hr)->withSession(['tenant_id' => $this->tenantId])->get(route('expense.view-all', ['search' => $e->fresh()->expense_number]));
        if ($res->status() === 403) {
            $this->markTestSkipped('HR cannot open View All here');
        }
        $res->assertOk()->assertSee($this->travel->name . ' › ' . $this->car->name)->assertSee('7 km × ₹12.00');
    }

    public function test_mobile_api_types_create_and_view_with_km(): void
    {
        $types = collect($this->withHeaders($this->api())->getJson('/api/expense-type')->assertOk()->json('data'));
        $subs = collect($types->firstWhere('id', $this->travel->id)['sub_types']);
        $this->assertNotEmpty($subs);
        $types = $subs; // Car / Bus are sub-types of Travel
        $car = $types->firstWhere('id', $this->car->id);
        $this->assertSame(['per_unit', 'km', 12], [$car['claim_mode'], $car['unit_label'], $car['rate_per_unit']]);
        $this->assertSame('amount', $types->firstWhere('id', $this->bus->id)['claim_mode']);

        $this->withHeaders($this->api())->post('/api/create-expense', [
            'expense_type' => $this->car->id, 'quantity' => '25', 'date' => now()->subDay()->toDateString(),
            'requirement_type' => 'reimbursement', 'description' => 'phpunit-per-unit',
        ])->assertOk()->assertJsonPath('success', true);

        $row = collect($this->withHeaders($this->api())->getJson('/api/view-expense')->assertOk()->json('data.expenses') ?? [])
            ->firstWhere('description', 'phpunit-per-unit');
        $this->assertNotNull($row, 'claim missing from view-expense');
        $this->assertEquals(300, $row['amount']);
        $this->assertEquals(25, $row['quantity']);
        $this->assertSame('km', $row['unit_label']);
    }

    public function test_approval_form_shows_type_and_km_not_the_type_id(): void
    {
        $e = $this->submit($this->car, ['quantity' => 4]);
        $html = view('client.user.profile.forms.expense-decide', [
            'expense' => DB::table('expenses')->where('id', $e->id)->first(), 'decision' => 'approved',
        ])->render();

        $this->assertStringContainsString(e($this->travel->name . ' › ' . $this->car->name), $html);
        $this->assertStringContainsString('4 km × ₹12.00', $html);
    }
}
