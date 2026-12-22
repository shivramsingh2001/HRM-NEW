<?php

namespace Tests\Feature\Expense;

use App\Models\Expense;
use App\Models\ExpenseBudget;
use App\Models\ExpenseType;
use App\Models\Tenant;
use App\Services\Expense\ExpenseBudgetService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Expense types can sit under a parent type, one level deep (Travel -> Taxi).
 * The "Parent type" select lists only active top-level types of the company.
 */
class ExpenseTypeParentTest extends TestCase
{
    use DatabaseTransactions;

    private int $tenantId;
    private User $admin;
    private ExpenseType $travel;
    private ExpenseType $taxi;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', '1')->whereNotNull('tenant_id')->orderBy('id')->first();
        if (! $admin) {
            $this->markTestSkipped('no active admin in the dev DB');
        }
        $this->admin = $admin;
        $this->tenantId = (int) $admin->tenant_id;
        app()->instance('current_tenant', Tenant::find($this->tenantId));

        $this->travel = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-travel-' . uniqid(), 'status' => 1]);
        $this->taxi = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-taxi-' . uniqid(), 'status' => 1, 'parent_id' => $this->travel->id]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('current_tenant');
        parent::tearDown();
    }

    private function http(): static
    {
        return $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId])->withHeaders(['Accept' => 'application/json']);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['name' => 'PHPUnit-new-' . uniqid(), 'description' => null, 'status' => 1];
    }

    // ------------------------------------------------------------- model

    public function test_relations_full_name_and_top_level_scope(): void
    {
        $this->assertSame($this->travel->id, $this->taxi->parent->id);
        $this->assertTrue($this->travel->children()->whereKey($this->taxi->id)->exists());
        $this->assertSame($this->travel->name . ' › ' . $this->taxi->name, $this->taxi->fullName());
        $this->assertSame($this->travel->name, $this->travel->fullName());
        $this->assertTrue(ExpenseType::topLevel()->whereKey($this->travel->id)->exists());
        $this->assertFalse(ExpenseType::topLevel()->whereKey($this->taxi->id)->exists());
    }

    public function test_picker_lists_sub_types_right_after_their_parent_and_hides_them_when_parent_inactive(): void
    {
        $ids = ExpenseType::forPicker()->pluck('id')->all();
        $at = array_search($this->travel->id, $ids, true);
        $this->assertNotFalse($at);
        $this->assertSame($this->taxi->id, $ids[$at + 1]);
        $this->assertSame(1, ExpenseType::forPicker()->firstWhere('id', $this->taxi->id)->depth);

        $this->travel->update(['status' => 0]);
        $this->assertFalse(ExpenseType::forPicker()->contains('id', $this->taxi->id));
        // …but the Expense Types page still shows both.
        $this->assertTrue(ExpenseType::forManagePage()->contains('id', $this->taxi->id));
    }

    // ------------------------------------------------------------- page + create/update

    public function test_page_parent_select_lists_only_active_top_level_types(): void
    {
        $res = $this->http()->get(route('expense-type.index'))->assertOk();
        $options = $res->viewData('parentOptions')->pluck('id');
        $this->assertTrue($options->contains($this->travel->id));
        $this->assertFalse($options->contains($this->taxi->id));
        $res->assertSee('Parent type');
    }

    public function test_create_with_and_without_parent(): void
    {
        $this->http()->post(route('expense-type.create'), $this->payload(['parent_id' => $this->travel->id]))->assertOk();
        $this->assertSame(2, $this->travel->children()->count());

        $this->http()->post(route('expense-type.create'), $this->payload(['name' => 'PHPUnit-top-' . uniqid(), 'parent_id' => '']))->assertOk();
        $this->assertNull(ExpenseType::latest('id')->first()->parent_id);
    }

    public function test_sub_type_cannot_be_a_parent(): void
    {
        $this->http()->post(route('expense-type.create'), $this->payload(['parent_id' => $this->taxi->id]))
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_inactive_or_other_company_parent_is_refused(): void
    {
        $this->travel->update(['status' => 0]);
        $this->http()->post(route('expense-type.create'), $this->payload(['parent_id' => $this->travel->id]))
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');

        $otherTenant = (int) DB::table('expense_types')->where('tenant_id', '!=', $this->tenantId)->whereNotNull('tenant_id')->value('tenant_id');
        if ($otherTenant) {
            $foreign = ExpenseType::withoutGlobalScopes()->create(['tenant_id' => $otherTenant, 'name' => 'PHPUnit-foreign-' . uniqid(), 'status' => 1]);
            $this->http()->post(route('expense-type.create'), $this->payload(['parent_id' => $foreign->id]))
                ->assertStatus(422)->assertJsonValidationErrors('parent_id');
        }
    }

    public function test_update_refuses_self_parent_and_moving_a_type_that_has_sub_types(): void
    {
        $other = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-other-' . uniqid(), 'status' => 1]);

        $this->http()->post(route('expense-type.update', $other->id), $this->payload(['id' => $other->id, 'name' => $other->name, 'parent_id' => $other->id]))
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');

        // Travel has Taxi under it, so it must stay top-level.
        $this->http()->post(route('expense-type.update', $this->travel->id), $this->payload(['id' => $this->travel->id, 'name' => $this->travel->name, 'parent_id' => $other->id]))
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_update_can_set_and_clear_the_parent(): void
    {
        $other = ExpenseType::create(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit-other-' . uniqid(), 'status' => 1]);

        $this->http()->post(route('expense-type.update', $other->id), $this->payload(['id' => $other->id, 'name' => $other->name, 'parent_id' => $this->travel->id]))->assertOk();
        $this->assertSame($this->travel->id, $other->fresh()->parent_id);

        $this->http()->post(route('expense-type.update', $other->id), $this->payload(['id' => $other->id, 'name' => $other->name, 'parent_id' => '']))->assertOk();
        $this->assertNull($other->fresh()->parent_id);
    }

    // ------------------------------------------------------------- dropdowns (phase 3)

    /** The sub-type option comes right after its parent's option, indented. */
    private function assertGrouped(string $html): void
    {
        $parentAt = strpos($html, 'value="' . $this->travel->id . '"');
        $childAt = strpos($html, 'value="' . $this->taxi->id . '"');
        $this->assertNotFalse($parentAt, 'parent option missing');
        $this->assertNotFalse($childAt, 'sub-type option missing');
        $this->assertGreaterThan($parentAt, $childAt);
        $this->assertStringContainsString('data-full-name="' . e($this->travel->name . ' › ' . $this->taxi->name) . '"', $html);
        $this->assertStringContainsString('&nbsp;&nbsp;&nbsp;— ' . $this->taxi->name, $html);
    }

    public function test_expense_pages_list_sub_types_under_their_parent(): void
    {
        foreach (['expense.index', 'expense.view-all', 'expense.budgets.index', 'expense.payments.batch'] as $route) {
            $res = $this->http()->get(route($route));
            if ($res->status() !== 200) {
                $this->fail("{$route} returned HTTP {$res->status()}");
            }
            $this->assertGrouped($res->getContent());
        }
    }

    public function test_filter_tag_shows_the_full_name(): void
    {
        $this->http()->get(route('expense.view-all', ['expense_type' => $this->taxi->id]))->assertOk()
            ->assertSee('Category: ' . $this->travel->name . ' › ' . $this->taxi->name);
    }

    public function test_mobile_api_types_keep_old_keys_and_nest_sub_types(): void
    {
        $employee = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', '1')->first();
        if (! $employee) {
            $this->markTestSkipped('no active employee in this company');
        }
        $headers = ['Authorization' => 'Bearer ' . auth('api')->login($employee), 'Accept' => 'application/json'];
        if ($employee->last_login_token !== null) {
            $headers['Device-Token'] = $employee->last_login_token; // CheckSingleDeviceLogin
        }
        $data = collect($this->withHeaders($headers)->getJson('/api/expense-type')->assertOk()->json('data'));

        // Old keys first; sub-types are nested under their parent, not listed at the top level.
        $this->assertNull($data->firstWhere('id', $this->taxi->id), 'sub-type must not be at the top level');
        $travel = $data->firstWhere('id', $this->travel->id);
        $this->assertNotNull($travel);
        $keys = ['id', 'name', 'description', 'claim_mode', 'unit_label', 'rate_per_unit', 'sub_types'];
        $this->assertSame($keys, array_keys($travel));
        $taxi = collect($travel['sub_types'])->firstWhere('id', $this->taxi->id);
        $this->assertNotNull($taxi);
        $this->assertSame($keys, array_keys($taxi));
        $this->assertSame([], $taxi['sub_types']);
    }

    // ------------------------------------------------------------- filters, budgets, reports (phase 4)

    private function claim(ExpenseType $type, array $o = []): Expense
    {
        return Expense::create($o + [
            'tenant_id' => $this->tenantId, 'user_id' => $this->admin->id, 'expense_type' => $type->id, 'amount' => 100,
            'date' => now()->subDay()->toDateString(), 'requirement_type' => 'reimbursement', 'status' => 'pending',
            'description' => 'phpunit-parent-type',
        ]);
    }

    public function test_family_ids_cover_a_parent_and_its_sub_types_only(): void
    {
        $this->assertEqualsCanonicalizing([$this->travel->id, $this->taxi->id], ExpenseType::familyIds($this->travel->id));
        $this->assertSame([$this->taxi->id], ExpenseType::familyIds($this->taxi->id));
        $this->assertEqualsCanonicalizing([$this->travel->id, $this->taxi->id], ExpenseType::familyIds($this->travel->id, $this->tenantId));
    }

    public function test_filtering_by_a_parent_lists_its_sub_type_claims_too(): void
    {
        $onParent = $this->claim($this->travel);
        $onChild = $this->claim($this->taxi);

        $parentPage = $this->http()->get(route('expense.view-all', ['expense_type' => $this->travel->id, 'search' => 'phpunit-parent-type']))->assertOk()->getContent();
        $this->assertStringContainsString($onParent->fresh()->expense_number, $parentPage);
        $this->assertStringContainsString($onChild->fresh()->expense_number, $parentPage);

        $childPage = $this->http()->get(route('expense.view-all', ['expense_type' => $this->taxi->id, 'search' => 'phpunit-parent-type']))->assertOk()->getContent();
        $this->assertStringNotContainsString($onParent->fresh()->expense_number, $childPage);
        $this->assertStringContainsString($onChild->fresh()->expense_number, $childPage);
    }

    public function test_pay_batch_filter_by_parent_includes_sub_types_and_shows_full_name(): void
    {
        $onParent = $this->claim($this->travel, ['status' => 'approved']);
        $onChild = $this->claim($this->taxi, ['status' => 'approved']);

        $data = collect($this->http()->getJson(route('expense.payments.batch.payable', ['expense_type' => $this->travel->id, 'search' => 'phpunit-parent-type']))->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing([$onParent->id, $onChild->id], $data->pluck('id')->all());
        $this->assertSame($this->travel->name . ' › ' . $this->taxi->name, $data->firstWhere('id', $onChild->id)['type_name']);
    }

    public function test_a_parent_budget_counts_and_applies_to_sub_type_claims(): void
    {
        $svc = app(ExpenseBudgetService::class);
        $fy = $svc->fiscalYearFor(now()->subDay());
        $budget = ExpenseBudget::create(['tenant_id' => $this->tenantId, 'fiscal_year' => $fy, 'expense_type_id' => $this->travel->id,
            'allocated_amount' => 1000, 'used_amount' => 0, 'remaining_amount' => 1000, 'enforcement' => 'warn']);
        $childBudget = ExpenseBudget::create(['tenant_id' => $this->tenantId, 'fiscal_year' => $fy, 'expense_type_id' => $this->taxi->id,
            'allocated_amount' => 500, 'used_amount' => 0, 'remaining_amount' => 500, 'enforcement' => 'warn']);

        $this->claim($this->travel, ['status' => 'approved', 'amount' => 100]);
        $this->claim($this->taxi, ['status' => 'approved', 'amount' => 250]);

        $this->assertSame(35000, $svc->usedCents($budget), 'parent budget = own + sub-type spend');
        $this->assertSame(25000, $svc->usedCents($childBudget), 'sub-type budget = only its own spend');

        $applies = $svc->applicable($this->claim($this->taxi))->pluck('id')->all();
        $this->assertContains($budget->id, $applies);
        $this->assertContains($childBudget->id, $applies);
        $this->assertNotContains($childBudget->id, $svc->applicable($this->claim($this->travel))->pluck('id')->all());

        $this->assertStringContainsString($this->travel->name . ' (incl. sub-types)', $svc->describe($budget->load('expenseType')));
        $this->assertStringContainsString($this->travel->name . ' › ' . $this->taxi->name, $svc->describe($childBudget->load('expenseType')));
    }

    public function test_summary_report_labels_sub_types_and_rolls_them_up_by_main_category(): void
    {
        $this->claim($this->travel, ['status' => 'approved', 'amount' => 100]);
        $this->claim($this->taxi, ['status' => 'approved', 'amount' => 250]);
        $period = ['from' => now()->subDays(2)->toDateString(), 'to' => now()->toDateString(), 'requirement_type' => 'all'];

        $byCategory = $this->http()->get(route('expense.reports.show', 'summary') . '?' . http_build_query($period + ['group' => 'category']));
        if ($byCategory->status() === 403) {
            $this->markTestSkipped('reports feature is off for this company');
        }
        $byCategory->assertOk()->assertSee($this->travel->name . ' › ' . $this->taxi->name);

        $rows = collect($this->http()->get(route('expense.reports.show', 'summary') . '?' . http_build_query($period + ['group' => 'main_category']))
            ->assertOk()->assertSee('Main category')->viewData('rows'));
        $travelRow = $rows->first(fn ($r) => $r[0] === $this->travel->name);
        $this->assertNotNull($travelRow, 'Travel row missing');
        $this->assertSame(2, $travelRow[1], 'both claims roll up under the parent');
        $this->assertFalse($rows->contains(fn ($r) => $r[0] === $this->taxi->name));
    }

    // ------------------------------------------------------------- "How is it claimed?" (per-km plan, phase 2)

    public function test_create_a_per_km_sub_type_with_default_unit(): void
    {
        $name = 'PHPUnit-car-' . uniqid();
        $this->http()->post(route('expense-type.create'), $this->payload(['name' => $name, 'parent_id' => $this->travel->id,
            'claim_mode' => 'per_unit', 'rate_per_unit' => '12.50', 'unit_label' => '']))->assertOk();

        $car = ExpenseType::where('name', $name)->first();
        $this->assertTrue($car->isPerUnit());
        $this->assertSame('km', $car->unit_label);
        $this->assertSame('12.50', (string) $car->rate_per_unit);
    }

    public function test_per_unit_needs_a_positive_rate(): void
    {
        $this->http()->post(route('expense-type.create'), $this->payload(['claim_mode' => 'per_unit']))
            ->assertStatus(422)->assertJsonValidationErrors('rate_per_unit');
        $this->http()->post(route('expense-type.create'), $this->payload(['claim_mode' => 'per_unit', 'rate_per_unit' => '0']))
            ->assertStatus(422)->assertJsonValidationErrors('rate_per_unit');
        $this->http()->post(route('expense-type.create'), $this->payload(['claim_mode' => 'nonsense']))
            ->assertStatus(422)->assertJsonValidationErrors('claim_mode');
    }

    public function test_switching_back_to_typed_amount_clears_rate_and_unit(): void
    {
        $this->http()->post(route('expense-type.update', $this->taxi->id), $this->payload(['id' => $this->taxi->id, 'name' => $this->taxi->name,
            'parent_id' => $this->travel->id, 'claim_mode' => 'per_unit', 'rate_per_unit' => '9', 'unit_label' => 'mile']))->assertOk();
        $this->assertSame('mile', $this->taxi->fresh()->unit_label);

        $this->http()->post(route('expense-type.update', $this->taxi->id), $this->payload(['id' => $this->taxi->id, 'name' => $this->taxi->name,
            'parent_id' => $this->travel->id, 'claim_mode' => 'amount', 'rate_per_unit' => '9', 'unit_label' => 'mile']))->assertOk();
        $fresh = $this->taxi->fresh();
        $this->assertSame('amount', $fresh->claim_mode);
        $this->assertNull($fresh->rate_per_unit);
        $this->assertNull($fresh->unit_label);
    }

    public function test_page_shows_the_rate_badge_and_the_fields(): void
    {
        $this->taxi->update(['claim_mode' => 'per_unit', 'unit_label' => 'km', 'rate_per_unit' => 12]);

        $this->http()->get(route('expense-type.index'))->assertOk()
            ->assertSee('How is it claimed?')
            ->assertSee('₹12.00 / km')
            ->assertSee('data-claim_mode="per_unit"', false);
    }

    public function test_keeping_an_existing_parent_that_became_inactive_is_allowed(): void
    {
        $this->travel->update(['status' => 0]);
        $this->http()->post(route('expense-type.update', $this->taxi->id), $this->payload(['id' => $this->taxi->id, 'name' => $this->taxi->name, 'parent_id' => $this->travel->id]))->assertOk();
        $this->assertSame($this->travel->id, $this->taxi->fresh()->parent_id);
    }
}
