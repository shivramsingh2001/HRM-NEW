<?php

namespace Tests\Feature;

use App\Models\AttendanceLocation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\EmployeeAttendanceLocations;
use App\Services\Audit\AuditLogPresenter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Several attendance locations per employee (2026-12-28): storage, primary,
 * audit log. Shared dev DB — everything runs in a transaction that is rolled back.
 */
class EmployeeAttendanceLocationsTest extends TestCase
{
    private User $employee;

    /** @var int[] */
    private array $locations = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        $this->employee = User::withoutGlobalScopes()->whereNotNull('tenant_id')->where('status', 1)
            ->whereHas('jobDetails')->firstOrFail();
        app()->instance('current_tenant', Tenant::findOrFail($this->employee->tenant_id));
        foreach (['A', 'B', 'C'] as $n) {
            $this->locations[] = AttendanceLocation::create([
                'tenant_id' => $this->employee->tenant_id, 'name' => "Loc {$n} ".uniqid(), 'status' => 1,
                'latitude' => 28.6, 'longitude' => 77.2, 'radius' => 50, 'geofence_enabled' => true,
            ])->id;
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function service(): EmployeeAttendanceLocations
    {
        return app(EmployeeAttendanceLocations::class);
    }

    private function auditRows()
    {
        return DB::table('audit_logs')->where('action', 'employee.attendance_locations_changed')
            ->where('entity_id', $this->employee->id)->orderByDesc('id');
    }

    public function test_saves_the_full_set_with_the_first_as_primary(): void
    {
        [$a, $b, $c] = $this->locations;
        $this->assertSame($b, $this->service()->sync($this->employee, [$b, (string) $a, $c, $a]));

        $this->assertSame([$b, $a, $c], $this->service()->ids($this->employee));
        $rows = DB::table('user_attendance_locations')->where('user_id', $this->employee->id)->get();
        $this->assertCount(3, $rows);
        $this->assertSame([$b], $rows->where('is_primary', 1)->pluck('attendance_location_id')->map(fn ($i) => (int) $i)->values()->all());
        $this->assertSame([(int) $this->employee->tenant_id], $rows->pluck('tenant_id')->map(fn ($i) => (int) $i)->unique()->values()->all());
    }

    public function test_changing_and_clearing_the_set(): void
    {
        [$a, $b, $c] = $this->locations;
        $this->service()->sync($this->employee, [$a, $b]);
        $this->assertSame($c, $this->service()->sync($this->employee, [$c, $b]));
        $this->assertSame([$c, $b], $this->service()->ids($this->employee));

        $this->assertNull($this->service()->sync($this->employee, [null, '', '0']));
        $this->assertSame([], $this->service()->ids($this->employee));
    }

    public function test_audit_log_only_when_more_than_one_location_is_involved_and_shows_names(): void
    {
        [$a, $b] = $this->locations;
        $this->service()->sync($this->employee, []);
        $start = $this->auditRows()->count();

        $this->service()->sync($this->employee, [$a]); // logged as office_branch by the job details save
        $this->assertSame($start, $this->auditRows()->count());
        $this->service()->sync($this->employee, [$a, $b]);
        $this->assertSame($start + 1, $this->auditRows()->count());
        $this->service()->sync($this->employee, [$a, $b]);
        $this->assertSame($start + 1, $this->auditRows()->count());

        $row = $this->auditRows()->first();
        $shown = app(AuditLogPresenter::class)->present([(object) ((array) $row + [
            'src' => 'change', 'subject_name' => null, 'subject_code' => null, 'reason' => null, 'channel' => 'web',
            'ip' => null, 'actor_name' => null, 'actor_role' => null,
        ])], (int) $this->employee->tenant_id)->first();
        $names = AttendanceLocation::whereIn('id', [$a, $b])->orderBy('id')->pluck('name')->all();
        $this->assertSame('Attendance Locations', $shown['changes'][0]['label']);
        $this->assertSame($names[0], $shown['changes'][0]['old']);
        $this->assertSame(implode(', ', $names), $shown['changes'][0]['new']);
    }

    public function test_a_secondary_location_cannot_be_deleted_from_the_database(): void
    {
        [$a, $b] = $this->locations;
        $this->service()->sync($this->employee, [$a, $b]);

        $this->expectException(QueryException::class);
        DB::table('attendance_locations')->where('id', $b)->delete();
    }

    private function actingAsAdmin(): void
    {
        $this->actingAs(User::where('tenant_id', $this->employee->tenant_id)->where('role', 'admin')->where('status', 1)->firstOrFail());
    }

    private function postStep3(mixed $branch): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('employee.update.step', encrypt($this->employee->id)), ['step' => 3, 'branch' => $branch]);
    }

    private function assertSaved(array $all): void
    {
        $primary = DB::table('user_job_details')->where('user_id', $this->employee->id)->value('office_branch');
        $this->assertSame($all[0] ?? null, $primary === null ? null : (int) $primary);
        $this->assertSame($all, $this->service()->ids($this->employee));
    }

    public function test_step_3_saves_several_one_or_no_locations(): void
    {
        $this->actingAsAdmin();
        [$a, $b, $c] = $this->locations;

        $this->postStep3([$c, $a])->assertOk();
        $this->assertSaved([$c, $a]);
        $this->postStep3((string) $b)->assertOk(); // a page opened before the multiselect posts one id
        $this->assertSaved([$b]);
        $this->postStep3('0')->assertOk();
        $this->assertSaved([]);
    }

    public function test_all_locations_option_is_shown_and_clears_the_set(): void
    {
        $one = new AttendanceLocation(['name' => 'One', 'status' => 1, 'geofence_enabled' => 1]);
        $one->id = 5;
        $render = fn (array $selected) => view('client.user.partials.attendance-locations-select', ['locations' => collect([$one]), 'selected' => $selected])->render();

        $this->assertMatchesRegularExpression('/<option value="0"\s+selected>All Locations/', $render([]));
        $this->assertDoesNotMatchRegularExpression('/<option value="0"\s+selected/', $render([5]));
        $this->assertSame([], EmployeeAttendanceLocations::fromInput(['0']));
    }

    public function test_step_3_rejects_unknown_and_other_company_locations(): void
    {
        $this->actingAsAdmin();
        [$a] = $this->locations;
        $this->postStep3([$a])->assertOk();

        $otherTenant = (int) DB::table('tenants')->where('id', '!=', $this->employee->tenant_id)->value('id');
        $foreign = DB::table('attendance_locations')->insertGetId(['tenant_id' => $otherTenant, 'name' => 'Foreign '.uniqid(), 'status' => 1]);
        foreach ([$foreign, 999999999, 'abc'] as $bad) {
            $this->postStep3([$a, $bad])->assertStatus(422)->assertJsonValidationErrors('branch.1');
        }
        $this->assertSaved([$a]);
    }

    public function test_forms_show_the_multiselect_with_the_primary_first_and_keep_inactive_ones(): void
    {
        $this->actingAsAdmin();
        [$a, $b, $c] = $this->locations;
        $this->service()->sync($this->employee, [$c, $a]);
        AttendanceLocation::whereIn('id', [$a, $b])->update(['status' => 0]); // a: assigned, b: not
        $id = encrypt($this->employee->id);

        foreach ([route('employee.edit', $id), route('employee.profile.form', ['id' => $id, 'form' => 'job'])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match('~<select name="branch\[\]".*?</select>~s', $html, $m), $url);
            preg_match_all('~value="(\d+)"[^>]* selected~', $m[0], $selected);
            $this->assertSame([$c, $a], array_map('intval', $selected[1]), $url);
            $this->assertStringContainsString(' (inactive)', $m[0]);
            $this->assertStringNotContainsString("value=\"{$b}\"", $m[0]);
        }

        foreach (['employee.index', 'employee.create'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('name="branch[]"', false)->assertSee('attendance-locations.js', false);
        }

        $saved = $this->getJson(route('employee.load.data', ['employee_id' => $this->employee->employee_id]))->assertOk()->json('data.job.attendance_locations');
        $this->assertSame([$c, $a], array_column($saved, 'id'));
        $this->assertSame([true, false], array_map('boolval', array_column($saved, 'status')));
    }
}
