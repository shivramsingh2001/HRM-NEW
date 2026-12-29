<?php

namespace Tests\Feature;

use App\Models\AttendanceLocation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\Attendance\EmployeeAttendanceLocations;
use App\Services\AuditLogger;
use App\Services\FeatureService;
use App\Services\User\EmployeeListQuery;
use App\Services\User\EmployeeReportingHeads;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Employee page → tick employees → change one job field for all (bulk edit plan,
 * 2026-12-28). Shared dev DB, everything rolled back.
 */
class EmployeeBulkUpdateTest extends TestCase
{
    private int $tenantId;

    private int $otherTenantId;

    private User $admin;

    /** @var \Illuminate\Support\Collection<int, User> three employees with a job row */
    private $staff;

    /** @var int[] two people who can be a reporting head */
    private array $heads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 5')->orderBy('tenant_id')->value('tenant_id');
        $this->otherTenantId = (int) DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id');
        app()->instance('current_tenant', Tenant::findOrFail($this->tenantId));
        DB::beginTransaction();
        $this->admin = User::where('role', 'admin')->where('status', 1)->firstOrFail();
        $people = User::where('role', 'employee')->where('status', 1)->whereHas('jobDetails')->orderBy('id')->take(5)->get();
        $this->staff = $people->take(3);
        $this->heads = $people->slice(3)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        DB::table('users')->whereIn('id', $this->heads)->update(['role' => 'manager']);
        DB::table('user_job_details')->whereIn('user_id', $this->ids())->update(['leaving_date' => null, 'employment_type' => 'full-time', 'type' => 'office',
            'joining_date' => '2024-01-10', 'leave_assigned' => null, 'attendance_type' => 'manual_attendance', 'branch_id' => null]);
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        app(FeatureService::class)->bust($this->tenantId);
        parent::tearDown();
    }

    /** @return int[] */
    private function ids(): array
    {
        return $this->staff->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @param array<string, mixed> $data @param int[]|null $ids */
    private function bulk(string $action, array $data, ?array $ids = null): TestResponse
    {
        return $this->postJson(route('employee.bulk-update'), $data + ['action' => $action, 'user_ids' => $ids ?? $this->ids()]);
    }

    /** @return int[] [updated, unchanged, failed] */
    private function counts(TestResponse $response): array
    {
        $response->assertOk();

        return array_map(fn ($key) => count($response->json("data.{$key}")), ['updated', 'unchanged', 'failed']);
    }

    private function job(int $i): UserJobDetail
    {
        return UserJobDetail::where('user_id', $this->staff[$i]->id)->firstOrFail();
    }

    private function make(string $table, ?int $tenantId = null, int $status = 1): int
    {
        $extra = match ($table) {
            'departments' => ['department_head' => $this->admin->id],
            'attendance_locations' => ['latitude' => 28.6, 'longitude' => 77.2, 'radius' => 50],
            default => [],
        };

        return (int) DB::table($table)->insertGetId($extra + ['tenant_id' => $tenantId ?? $this->tenantId, 'name' => 'PHPUnit '.uniqid(), 'status' => $status]);
    }

    private function feature(string $key, bool $on): void
    {
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenantId, 'feature_key' => $key], ['is_enabled' => $on, 'overridden_by' => 1]);
        app(FeatureService::class)->bust($this->tenantId);
    }

    public function test_each_plain_field_changes_only_that_field(): void
    {
        foreach (['branches', 'attendance', 'attendance_face'] as $feature) {
            $this->feature($feature, true);
        }
        $fields = ['department' => ['department', $this->make('departments')], 'designation' => ['designation', $this->make('designations')],
            'employment_type' => ['employment_type', 'contract'], 'branch' => ['branch_id', $this->make('company_branches')],
            'attendance_type' => ['attendance_type', 'face_verification']];
        foreach ($fields as $action => [$column, $value]) {
            $before = $this->job(0)->getAttributes();
            $this->assertSame([3, 0, 0], $this->counts($this->bulk($action, ['value' => $value])), $action);
            $changed = array_keys(array_diff_assoc($this->job(0)->getAttributes(), $before));
            $this->assertSame([$column], array_values(array_diff($changed, ['updated_at'])), $action);
            $this->assertEquals($value, $this->job(2)->getAttribute($column));
            $this->assertSame([0, 3, 0], $this->counts($this->bulk($action, ['value' => $value])), $action.' again');
        }
        $this->assertSame([3, 0, 0], $this->counts($this->bulk('branch', ['value' => null])));
        $this->assertNull($this->job(1)->getAttribute('branch_id'));
    }

    public function test_reporting_heads_replace_add_and_never_self(): void
    {
        [$h1, $h2] = $this->heads;
        $service = app(EmployeeReportingHeads::class);
        $this->bulk('reporting_head', ['mode' => 'replace', 'heads' => [$h1]])->assertOk();
        $this->assertSame([$h1], $service->ids($this->staff[0]));
        $this->assertSame([3, 0, 0], $this->counts($this->bulk('reporting_head', ['mode' => 'add', 'heads' => [$h2]])));
        $this->assertSame([$h1, $h2], $service->ids($this->staff[1]));
        $this->assertSame($h1, (int) $this->job(1)->getAttribute('reporting_head'), 'the primary stays');
        $this->assertSame([0, 3, 0], $this->counts($this->bulk('reporting_head', ['mode' => 'add', 'heads' => [$h2]])));

        // A head among the chosen employees: not updated on their own, the others are.
        $response = $this->bulk('reporting_head', ['mode' => 'replace', 'heads' => [$h2]], [$this->ids()[0], $h2]);
        $this->assertSame([1, 0, 1], $this->counts($response));
        $this->assertStringContainsString('own reporting head', $response->json('data.failed.0.reason'));
        $this->assertSame([1, 0, 0], $this->counts($this->bulk('reporting_head', ['mode' => 'replace', 'heads' => [$h2, $h1]], [$h2])));
        $this->assertSame([$h1], $service->ids(User::find($h2)));

        // An older row that has only the single head column keeps it on Add.
        DB::table('user_reporting_heads')->where('user_id', $this->ids()[2])->delete();
        $this->bulk('reporting_head', ['mode' => 'add', 'heads' => [$h2]], [$this->ids()[2]])->assertOk();
        $this->assertSame([$h1, $h2], $service->ids($this->staff[2]));

        $this->bulk('reporting_head', ['mode' => 'replace', 'heads' => [$this->ids()[0]]])->assertStatus(422); // a plain employee
    }

    public function test_work_type_and_location_together_or_alone(): void
    {
        $locations = app(EmployeeAttendanceLocations::class);
        [$a, $b] = [$this->make('attendance_locations'), $this->make('attendance_locations')];
        $this->bulk('work_location', ['location_mode' => 'all'])->assertOk();

        // All Locations + Add stays All Locations; the work type still changes.
        $this->assertSame([0, 3, 0], $this->counts($this->bulk('work_location', ['location_mode' => 'add', 'locations' => [$a]])));
        $this->assertSame([], $locations->allowedIds($this->staff[0]));
        $this->assertSame([3, 0, 0], $this->counts($this->bulk('work_location', ['type' => 'field', 'location_mode' => 'replace', 'locations' => [$a]])));
        $this->assertSame(['field', $a], [$this->job(0)->type, (int) $this->job(0)->getAttribute('office_branch')]);

        $this->assertSame([3, 0, 0], $this->counts($this->bulk('work_location', ['location_mode' => 'add', 'locations' => [$b]])));
        $this->assertSame([$a, $b], $locations->ids($this->staff[1]));
        $this->assertSame(['field', $a], [$this->job(1)->type, (int) $this->job(1)->getAttribute('office_branch')]);
        $this->bulk('work_location', ['type' => 'office', 'location_mode' => 'keep'])->assertOk();
        $this->assertSame([$a, $b], $locations->ids($this->staff[1]));
        $this->bulk('work_location', ['location_mode' => 'all'])->assertOk();
        $this->assertNull($this->job(1)->getAttribute('office_branch'));
        $this->bulk('work_location', ['location_mode' => 'keep'])->assertStatus(422);
        $this->bulk('work_location', ['location_mode' => 'replace'])->assertStatus(422);
    }

    public function test_leave_types_replace_and_add(): void
    {
        [$a, $b] = [$this->make('leave_types'), $this->make('leave_types')];
        $this->assertSame([3, 0, 0], $this->counts($this->bulk('leave_types', ['mode' => 'replace', 'leave_types' => [$a]])));
        $this->assertSame([3, 0, 0], $this->counts($this->bulk('leave_types', ['mode' => 'add', 'leave_types' => [$b]])));
        $this->assertSame([$a, $b], $this->job(0)->assignedLeaveTypeIds());
        $this->assertSame([0, 3, 0], $this->counts($this->bulk('leave_types', ['mode' => 'replace', 'leave_types' => [$b, $a]])));
        $this->bulk('leave_types', ['mode' => 'replace', 'leave_types' => []])->assertStatus(422);
    }

    public function test_joining_dates_same_for_all_or_one_each(): void
    {
        [$one, $two, $three] = $this->ids();
        $this->assertSame([3, 0, 0], $this->counts($this->bulk('joining_date', ['joining_date' => '2025-06-01'])));
        DB::table('user_job_details')->where('user_id', $two)->update(['leaving_date' => '2025-12-31']);
        $response = $this->bulk('joining_date', ['dates' => [$one => '2025-07-01', $two => '2026-01-01']]);
        $this->assertSame([1, 0, 2], $this->counts($response), 'after the leaving date; no date given');
        $this->assertSame(['2025-07-01', '2025-06-01', '2025-06-01'], array_map(fn ($i) => substr($this->job($i)->joining_date, 0, 10), [0, 1, 2]));
        foreach ([[], ['joining_date' => ''], ['joining_date' => '01-06-2025'], ['dates' => [$one => 'x']]] as $bad) {
            $this->bulk('joining_date', $bad)->assertStatus(422);
        }
    }

    public function test_only_active_values_of_the_own_company_and_plan(): void
    {
        foreach (['department' => 'departments', 'designation' => 'designations'] as $action => $table) {
            $this->bulk($action, ['value' => $this->make($table, $this->otherTenantId)])->assertStatus(422);
            $this->bulk($action, ['value' => $this->make($table, status: 0)])->assertStatus(422);
            $this->bulk($action, ['value' => ''])->assertStatus(422);
        }
        $this->bulk('work_location', ['location_mode' => 'replace', 'locations' => [$this->make('attendance_locations', $this->otherTenantId)]])->assertStatus(422);
        $this->bulk('leave_types', ['mode' => 'add', 'leave_types' => [$this->make('leave_types', $this->otherTenantId)]])->assertStatus(422);
        $this->feature('attendance_face', false);
        $this->bulk('attendance_type', ['value' => 'face_verification'])->assertStatus(422);
        $this->feature('branches', false);
        $this->bulk('branch', ['value' => null])->assertStatus(422);
        $this->bulk('salary', ['value' => 1])->assertStatus(422);
        $this->bulk('employment_type', ['value' => 'contract'], range(1, 101))->assertStatus(422);
        $this->bulk('employment_type', ['value' => 'contract'], [])->assertStatus(422);
    }

    public function test_admins_and_other_companies_are_never_changed(): void
    {
        $foreign = (int) DB::table('users')->where('tenant_id', '!=', $this->tenantId)->where('role', 'employee')->value('id');
        $response = $this->bulk('employment_type', ['value' => 'contract'], [$this->ids()[0], $foreign, (int) $this->admin->id, 999999999]);
        $this->assertSame([1, 0, 3], $this->counts($response), 'one failure does not undo the others');
        $this->assertSame('contract', $this->job(0)->employment_type);
        $this->assertStringNotContainsString((string) DB::table('users')->where('id', $foreign)->value('name'), json_encode($response->json('data.failed')));
        $shown = $this->postJson(route('employee.bulk-values'), ['action' => 'department', 'user_ids' => [$foreign, (int) $this->admin->id]])->assertOk();
        $this->assertSame([], $shown->json('employees'));
    }

    public function test_only_admin_and_hr(): void
    {
        foreach (['manager' => false, 'employee' => false, 'hr' => true] as $role => $allowed) {
            DB::table('users')->where('id', $this->heads[0])->update(['role' => $role]);
            app('auth')->forgetGuards();
            $this->actingAs(User::find($this->heads[0]))->withSession(['tenant_id' => $this->tenantId]);
            $status = $this->bulk('employment_type', ['value' => 'part-time'])->status();
            $this->assertSame($allowed, $status === 200, "{$role}: {$status}");
            $this->assertSame($allowed, $this->getJson(route('employee.bulk-ids'))->status() === 200, $role);
        }
    }

    public function test_changes_are_audited(): void
    {
        $audit = $this->spy(AuditLogger::class);
        $this->bulk('reporting_head', ['mode' => 'replace', 'heads' => [$this->heads[0]]], [$this->ids()[0]])->assertOk();
        $this->bulk('employment_type', ['value' => 'contract'], [$this->ids()[0]])->assertOk();
        $audit->shouldHaveReceived('record')->withArgs(fn (...$a) => $a[3] === 'employee.reporting_heads_changed' && $a[7] === ['reporting_heads' => [$this->heads[0]]])->once();
        $audit->shouldHaveReceived('record')->withArgs(fn (...$a) => ($a[7]['employment_type'] ?? null) === 'contract')->once();
    }

    public function test_select_all_matching_equals_the_list(): void
    {
        $department = $this->make('departments');
        DB::table('user_job_details')->whereIn('user_id', array_slice($this->ids(), 0, 2))->update(['department' => $department]);
        DB::table('users')->where('id', $this->ids()[1])->update(['status' => 0]);
        config(['app.per_page' => 100000]);
        foreach ([[], ['department' => $department], ['department' => $department, 'status' => '0'], ['search' => $this->staff[0]->name], ['role' => 'manager'], ['user_id' => $this->ids()[2]]] as $filters) {
            $listed = $this->get(route('employee.index', $filters))->assertOk()->viewData('users')->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $ids = collect($this->getJson(route('employee.bulk-ids', $filters))->assertOk()->json('ids'))->sort()->values()->all();
            $this->assertSame($listed, $ids, json_encode($filters));
            $this->assertNotEmpty($ids);
        }
        $this->assertCount(1, app(EmployeeListQuery::class)->build(['department' => $department, 'status' => '0'])->get());
        $this->getJson(route('employee.bulk-ids').'?search[]=x')->assertStatus(422);
    }

    public function test_current_values_for_the_popup(): void
    {
        $id = $this->ids()[0];
        $location = AttendanceLocation::findOrFail($this->make('attendance_locations'));
        $this->bulk('work_location', ['type' => 'field', 'location_mode' => 'replace', 'locations' => [$location->id]])->assertOk();
        $this->bulk('reporting_head', ['mode' => 'replace', 'heads' => $this->heads])->assertOk();
        $current = fn (string $action) => $this->postJson(route('employee.bulk-values'), ['action' => $action, 'user_ids' => [$id]])->assertOk()->json('employees.0');
        $this->assertSame('Field · '.$location->name, $current('work_location')['current']);
        $this->assertStringStartsWith(User::find($this->heads[0])->name, $current('reporting_head')['current']);
        $this->assertSame(['10 Jan 2024', '2024-01-10'], [$current('joining_date')['current'], $current('joining_date')['date']]);
        $this->assertSame('Not set', $current('leave_types')['current']);
        $this->assertSame('Full-time', $current('employment_type')['current']);
    }

    public function test_page_shows_the_buttons_to_admin_and_hr_only(): void
    {
        $this->feature('branches', true);
        $page = $this->get(route('employee.index'))->assertOk()->assertSee('id="bulkEditModal"', false)->assertSee('class="lt-row-sel"', false);
        foreach (['reporting_head', 'department', 'designation', 'work_location', 'leave_types', 'joining_date', 'employment_type', 'branch', 'attendance_type'] as $action) {
            $page->assertSee('data-bulk-edit="'.$action.'"', false)->assertSee('data-be="'.$action.'"', false);
        }
        $this->feature('branches', false);
        $this->get(route('employee.index'))->assertOk()->assertDontSee('data-bulk-edit="branch"', false)->assertDontSee('data-be="branch"', false);

        app('auth')->forgetGuards();
        $this->actingAs(User::find($this->heads[0]))->withSession(['tenant_id' => $this->tenantId]);
        $this->get(route('employee.index'))->assertDontSee('data-bulk-edit=', false)->assertDontSee('id="bulkEditModal"', false);
    }

    public function test_an_employee_without_a_job_row_gets_one(): void
    {
        $id = $this->ids()[0];
        DB::table('user_reporting_heads')->where('user_id', $id)->delete();
        DB::table('user_job_details')->where('user_id', $id)->delete();
        $this->assertSame('Not set', $this->postJson(route('employee.bulk-values'), ['action' => 'work_location', 'user_ids' => [$id]])->json('employees.0.current'));
        $department = $this->make('departments');
        $this->assertSame([1, 0, 0], $this->counts($this->bulk('department', ['value' => $department], [$id])));
        $this->assertSame([1, 0, 0], $this->counts($this->bulk('reporting_head', ['mode' => 'add', 'heads' => [$this->heads[0]]], [$id])));
        $rows = DB::table('user_job_details')->where('user_id', $id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame([$this->tenantId, $department, $this->heads[0]], [(int) $rows[0]->tenant_id, (int) $rows[0]->department, (int) $rows[0]->reporting_head]);
    }

    public function test_the_employee_form_still_saves_heads_and_checks_the_attendance_method(): void
    {
        $id = $this->ids()[0];
        $this->bulk('reporting_head', ['mode' => 'replace', 'heads' => $this->heads], [$id])->assertOk();
        $this->feature('attendance', true);
        $this->feature('attendance_face', false);
        $this->postJson(route('employee.update-attendance-type'), ['id' => $id, 'attendance_type' => 'face_verification'])->assertStatus(403);
        $this->postJson(route('employee.update-attendance-type'), ['id' => $id, 'attendance_type' => 'manual_attendance'])->assertOk();
        // Step 3 of the edit form: the list it posts replaces the heads, without the employee themselves.
        $this->postJson(route('employee.update.step', encrypt($id)), ['step' => 3, 'reporting_head' => [$id, $this->heads[1]], 'type' => 'office'])->assertOk();
        $this->assertSame([$this->heads[1]], app(EmployeeReportingHeads::class)->ids(User::find($id)));
        $this->assertSame($this->heads[1], (int) $this->job(0)->getAttribute('reporting_head'));
    }

    public function test_assign_reportees_lists_the_right_people_and_adds_the_manager(): void
    {
        [$manager, $boss] = $this->heads;
        $everyone = [...$this->ids(), $manager, $boss];
        DB::table('user_reporting_heads')->whereIn('user_id', $everyone)->delete();
        DB::table('user_job_details')->whereIn('user_id', $everyone)->update(['reporting_head' => null]);
        $this->bulk('reporting_head', ['heads' => [$boss], 'mode' => 'replace'], [$manager, $this->ids()[0]])->assertOk();
        $url = route('employee.assignable-reportees', $manager);
        $options = fn () => collect($this->getJson($url)->assertOk()->json('options'))->keyBy('user_id');

        $before = $options();
        $this->assertFalse($before->has($manager), 'not themself');
        $this->assertFalse($before->has($boss), 'not their own head');
        $this->assertFalse($before->has($this->admin->id));
        $this->assertSame(User::find($boss)->name, $before[$this->ids()[0]]['heads']);
        $this->assertNull($before[$this->ids()[1]]['heads']);
        $this->assertSame($this->staff[1]->email, $before[$this->ids()[1]]['email']);

        $this->assertSame([2, 0, 0], $this->counts($this->bulk('reporting_head', ['heads' => [$manager], 'mode' => 'add'], [$this->ids()[0], $this->ids()[1]])));
        $this->assertSame([$boss, $manager], app(EmployeeReportingHeads::class)->ids($this->staff[0]));
        $this->assertSame($manager, (int) $this->job(1)->getAttribute('reporting_head'));
        $this->assertFalse($options()->has($this->ids()[0]));
        $this->assertContains($this->staff[1]->name, $this->getJson($url)->json('current'));

        $page = $this->get(route('employee.index', ['role' => 'manager']))->assertOk()->getContent();
        $this->assertStringContainsString('data-email="'.e(User::find($boss)->email).'"', $page); // reporting head lists show the email
        $this->assertStringContainsString($url.'"', $page);
        $this->assertStringNotContainsString('assignable-reportees/'.$this->ids()[0].'"', $this->get(route('employee.index'))->getContent());

        $this->getJson(route('employee.assignable-reportees', $this->ids()[0]))->assertNotFound(); // not a manager
        DB::table('users')->where('id', $boss)->update(['tenant_id' => $this->otherTenantId]);
        $this->getJson(route('employee.assignable-reportees', $boss))->assertNotFound();
        app('auth')->forgetGuards();
        $this->actingAs(User::find($manager))->withSession(['tenant_id' => $this->tenantId]);
        $this->getJson($url)->assertForbidden();
    }
}
