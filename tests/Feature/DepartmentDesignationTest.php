<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Department and Designation pages: optional head, A–Z order. Shared dev DB, everything rolled back. */
class DepartmentDesignationTest extends TestCase
{
    private int $tenantId;

    private User $admin;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 5')->orderBy('tenant_id')->value('tenant_id');
        app()->instance('current_tenant', Tenant::findOrFail($this->tenantId));
        DB::beginTransaction();
        $this->spy(AuditLogger::class);
        $this->admin = User::where('role', 'admin')->where('status', 1)->firstOrFail();
        $this->person = User::where('role', 'employee')->where('status', 1)->whereHas('jobDetails')->orderBy('id')->firstOrFail();
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function add(string $name, mixed $head = ''): Department
    {
        $this->postJson(route('department.create'), ['name' => $name, 'department_head' => $head])->assertOk();

        return Department::where('name', $name)->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    private function edit(Department $department, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('department.update', encrypt($department->id)), $data + ['name' => $department->name, 'status' => 1]);
    }

    public function test_head_is_optional_and_can_be_added_kept_and_removed(): void
    {
        $department = $this->add('PHPUnit No Head');
        $this->assertNull($department->getAttribute('department_head'));
        $this->assertSame(1, (int) $department->fresh()?->getAttribute('status'));
        $this->get(route('department.index'))->assertOk()->assertSee('Not assigned');
        $this->get(route('department.detail', encrypt($department->id)))->assertOk()->assertSee('Not assigned');

        $head = fn () => $department->fresh()?->getAttribute('department_head');
        $this->edit($department, ['department_head' => $this->person->id])->assertOk();
        $this->assertSame($this->person->id, (int) $head());
        $this->edit($department, ['description' => 'x'])->assertOk(); // head not sent: stays
        $this->assertSame($this->person->id, (int) $head());
        $this->edit($department, ['department_head' => ''])->assertOk();
        $this->assertNull($head());
    }

    public function test_head_must_be_of_the_company_and_may_lead_several_departments(): void
    {
        $this->add('PHPUnit A', $this->person->id);
        $this->add('PHPUnit B', $this->person->id);
        $foreign = DB::table('users')->where('tenant_id', '!=', $this->tenantId)->value('id');
        $this->postJson(route('department.create'), ['name' => 'PHPUnit C', 'department_head' => $foreign])->assertStatus(422)->assertJsonValidationErrors('department_head');
        $this->postJson(route('department.create'), ['name' => 'PHPUnit A'])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_an_inactive_head_stays_selectable(): void
    {
        $this->add('PHPUnit Inactive Head', $this->person->id);
        DB::table('users')->where('id', $this->person->id)->update(['status' => 0]);
        $this->get(route('department.index'))->assertOk()->assertSee($this->person->name.' (Inactive)');
    }

    public function test_only_admin_and_hr_may_save(): void
    {
        foreach (['employee' => 403, 'manager' => 403, 'hr' => 200] as $role => $status) {
            DB::table('users')->where('id', $this->person->id)->update(['role' => $role]);
            app('auth')->forgetGuards();
            $this->actingAs(User::find($this->person->id))->withSession(['tenant_id' => $this->tenantId]);
            $this->postJson(route('department.create'), ['name' => 'PHPUnit role '.$role])->assertStatus($status);
        }
    }

    public function test_lists_are_a_to_z_and_count_active_employees(): void
    {
        foreach (['departments' => 'department', 'designations' => 'designation'] as $table => $column) {
            $ids = [];
            foreach (['PHPUnit zeta', 'PHPUnit Alpha', 'PHPUnit mid'] as $name) {
                $ids[$name] = DB::table($table)->insertGetId(['tenant_id' => $this->tenantId, 'name' => $name, 'status' => 1]);
            }
            $people = User::where('role', 'employee')->where('status', 1)->whereHas('jobDetails')->orderBy('id')->take(2)->pluck('id');
            DB::table('user_job_details')->whereIn('user_id', $people)->update([$column => $ids['PHPUnit mid']]);
            DB::table('users')->where('id', $people[1])->update(['status' => 0]);

            $list = $this->get(route("{$column}.index"))->assertOk()->viewData($table);
            $this->assertSame(['PHPUnit Alpha', 'PHPUnit mid', 'PHPUnit zeta'], $list->pluck('name')->filter(fn ($n) => str_starts_with($n, 'PHPUnit '))->values()->all(), $table);
            $this->assertSame(1, (int) $list->firstWhere('id', $ids['PHPUnit mid'])->employees_count, "{$table}: the inactive one is not counted");
            DB::table('users')->where('id', $people[1])->update(['status' => 1]);

            $options = $this->get(route('employee.create'))->viewData($table);
            $this->assertSame(['PHPUnit Alpha', 'PHPUnit mid', 'PHPUnit zeta'], $options->pluck('name')->filter(fn ($n) => str_starts_with($n, 'PHPUnit '))->values()->all(), "form: {$table}");
        }
    }

    public function test_both_pages_have_the_table_the_cards_and_safe_filter_data(): void
    {
        $name = 'PHPUnit "><b>x</b>';
        $this->add($name, $this->person->id);
        DB::table('designations')->insert(['tenant_id' => $this->tenantId, 'name' => $name, 'status' => 0]);
        foreach (['department' => true, 'designation' => false] as $page => $head) {
            $html = $this->get(route("{$page}.index"))->assertOk()->assertDontSee('"><b>x</b>', false)
                ->assertSee('data-org-pane="table"', false)->assertSee('data-org-pane="cards"', false)->assertSee('data-org-filter="staffed"', false)->getContent();
            $this->assertSame($head, str_contains($html, 'data-org-filter="head"'), $page);
            $this->assertSame(2, substr_count($html, 'data-name="phpunit &quot;&gt;&lt;b&gt;x&lt;/b&gt;"'), "{$page}: one row and one card");
        }
    }

    public function test_designations_are_saved_by_admin_hr_and_edited_by_managers_too(): void
    {
        $id = DB::table('designations')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit edit me', 'status' => 1]);
        foreach (['employee' => [403, 403], 'manager' => [403, 200], 'hr' => [200, 200]] as $role => [$create, $update]) {
            DB::table('users')->where('id', $this->person->id)->update(['role' => $role]);
            app('auth')->forgetGuards();
            $this->actingAs(User::find($this->person->id))->withSession(['tenant_id' => $this->tenantId]);
            $this->postJson(route('designation.create'), ['name' => 'PHPUnit new '.$role])->assertStatus($create);
            $this->postJson(route('designation.update', encrypt($id)), ['name' => 'PHPUnit edit me', 'status' => 1])->assertStatus($update);
        }
    }
}
