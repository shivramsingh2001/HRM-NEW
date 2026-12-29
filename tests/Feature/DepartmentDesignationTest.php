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
        $this->get(route('department.index'))->assertOk()->assertSee('data-note="Inactive"', false);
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

    public function test_employees_are_added_moved_and_removed_on_the_detail_pages(): void
    {
        $job = fn (string $field) => DB::table('user_job_details')->where('user_id', $this->person->id)->value($field);
        $others = User::where('role', 'employee')->where('status', 1)->where('id', '!=', $this->person->id)->limit(2)->pluck('id')->all();
        foreach (['department', 'designation'] as $field) {
            $ids = [];
            foreach (['one', 'two'] as $n) {
                $ids[] = DB::table($field.'s')->insertGetId(['tenant_id' => $this->tenantId, 'name' => "PHPUnit {$field} {$n}", 'status' => 1]);
            }
            $add = fn (int $to, array $users) => $this->postJson(route('employee.bulk-update'), ['action' => $field, 'value' => $to, 'user_ids' => $users])->assertOk();
            $page = fn (int $id) => $this->get(route("{$field}.detail", encrypt($id)))->assertOk()->getContent();
            $remove = fn (int $from) => $this->postJson(route('employee.remove-from-group'), ['field' => $field, 'group_id' => $from, 'user_id' => $this->person->id]);
            $row = 'data-user="'.$this->person->id.'"';
            $option = '<option value="'.$this->person->id.'"';

            $before = $page($ids[0]);
            $this->assertStringContainsString($option, $before);
            $this->assertStringNotContainsString($row, $before);
            $add($ids[0], [$this->person->id, ...$others]);
            $after = $page($ids[0]);
            $this->assertStringContainsString('Total Members: 3', $after);
            app(\App\Services\User\EmployeeReportingHeads::class)->sync($this->person, $others);
            $this->assertStringContainsString('<td>'.e(User::find($others[0])->name.', '.User::find($others[1])->name).'</td>', $page($ids[0]), 'reporting heads');
            $this->assertStringContainsString($row, $after);
            $this->assertStringNotContainsString($option, $after);
            $this->assertStringContainsString("data-note=\"Now in: PHPUnit {$field} one\"", $page($ids[1]));

            $add($ids[1], [$this->person->id]);
            $remove($ids[0])->assertStatus(422); // moved meanwhile: the new one is kept
            $this->assertSame($ids[1], (int) $job($field));
            $other = $field === 'department' ? 'designation' : 'department';
            $kept = $job($other);
            $remove($ids[1])->assertOk();
            $this->assertNull($job($field));
            $this->assertSame($kept, $job($other));

            DB::table($field.'s')->where('id', $ids[0])->update(['status' => 0]);
            $this->assertStringNotContainsString('orgAddForm', $page($ids[0])); // inactive: only remove
        }
        $this->postJson(route('employee.remove-from-group'), ['field' => 'type', 'group_id' => 1, 'user_id' => $this->person->id])->assertStatus(422);
    }

    public function test_only_admin_and_hr_of_the_company_can_remove(): void
    {
        $id = DB::table('departments')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'PHPUnit guarded', 'status' => 1]);
        $foreign = DB::table('user_job_details')->join('users', 'users.id', '=', 'user_job_details.user_id')
            ->where('users.tenant_id', '!=', $this->tenantId)->where('users.role', 'employee')->whereNotNull('user_job_details.department')
            ->first(['users.id', 'user_job_details.department']);
        $this->assertNotNull($foreign);
        $this->postJson(route('employee.remove-from-group'), ['field' => 'department', 'group_id' => $foreign->department, 'user_id' => $foreign->id])->assertStatus(422);
        $this->assertSame((int) $foreign->department, (int) DB::table('user_job_details')->where('user_id', $foreign->id)->value('department'));

        foreach (['employee' => 403, 'manager' => 403, 'hr' => 200] as $role => $status) {
            DB::table('users')->where('id', $this->person->id)->update(['role' => $role]);
            DB::table('user_job_details')->where('user_id', $this->person->id)->update(['department' => $id]);
            app('auth')->forgetGuards();
            $this->actingAs(User::find($this->person->id))->withSession(['tenant_id' => $this->tenantId]);
            $this->postJson(route('employee.remove-from-group'), ['field' => 'department', 'group_id' => $id, 'user_id' => $this->person->id])->assertStatus($status);
        }
    }

    public function test_branch_page_adds_and_removes_employees_too(): void
    {
        $this->mock(\App\Services\FeatureService::class, function ($mock) {
            $mock->shouldReceive('enabledForCurrentTenant')->andReturnUsing(fn () => $this->branches);
            $mock->shouldIgnoreMissing(true);
        });
        [$one, $two] = array_map(fn ($n) => (int) DB::table('company_branches')->insertGetId(['tenant_id' => $this->tenantId, 'name' => "PHPUnit branch {$n}", 'status' => 1]), ['one', 'two']);
        DB::table('user_job_details')->where('user_id', $this->person->id)->update(['branch_id' => $one]);
        $current = fn () => DB::table('user_job_details')->where('user_id', $this->person->id)->value('branch_id');
        $remove = fn (int $from) => $this->postJson(route('employee.remove-from-group'), ['field' => 'branch', 'group_id' => $from, 'user_id' => $this->person->id]);

        $this->get(route('branch.detail', encrypt($two)))->assertOk()->assertSee('id="orgQuick"', false)
            ->assertSee('<option value="'.$this->person->id.'"', false)->assertSee('data-note="Now in: PHPUnit branch one"', false);
        $this->postJson(route('employee.bulk-update'), ['action' => 'branch', 'value' => $two, 'user_ids' => [$this->person->id]])->assertOk();
        $this->assertSame($two, (int) $current());
        $this->get(route('branch.detail', encrypt($two)))->assertOk()->assertSee('Total Members: 1')->assertSee('data-user="'.$this->person->id.'"', false);
        $remove($one)->assertStatus(422);
        $remove($two)->assertOk();
        $this->assertNull($current());

        $this->branches = false; // not in the plan
        $remove($two)->assertForbidden();
    }

    private bool $branches = true;
}
