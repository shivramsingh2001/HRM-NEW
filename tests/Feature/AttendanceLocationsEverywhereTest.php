<?php

namespace Tests\Feature;

use App\Http\Controllers\AttendanceLocation\AttendanceLocationController;
use App\Models\ApprovalWorkflow;
use App\Models\AttendanceLocation;
use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\EmployeeAttendanceLocations;
use App\Services\Biometric\BiometricRosterService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An employee's additional locations count everywhere, not only the primary:
 * report columns and filters, biometric rosters, deleting a location, approval
 * scope, profile and AI API. Shared dev DB, rolled back.
 */
class AttendanceLocationsEverywhereTest extends TestCase
{
    private User $admin;

    private User $employee;

    /** @var array<string, int> */
    private array $loc = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        // The company with the most attendance, so every report has rows to build.
        $tenantId = (int) DB::table('attendances')->groupBy('tenant_id')->orderByRaw('COUNT(*) DESC')->value('tenant_id');
        $this->admin = User::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('role', 'admin')->where('status', 1)->firstOrFail();
        app()->instance('current_tenant', Tenant::findOrFail($tenantId));

        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'Many Places '.uniqid(), 'email' => 'mp.'.uniqid().'@phpunit.test', 'employee_id' => 'MP'.random_int(100000, 999999),
            'password' => bcrypt('x'), 'role' => 'employee', 'status' => 1, 'tenant_id' => $tenantId,
        ]);
        foreach (['Zeta', 'Alpha', 'Other'] as $n) {
            $this->loc[$n] = AttendanceLocation::create(['tenant_id' => $tenantId, 'name' => $n.uniqid(), 'status' => 1, 'geofence_enabled' => true,
                'latitude' => 10, 'longitude' => 20, 'radius' => 50])->id;
        }
        $primary = app(EmployeeAttendanceLocations::class)->sync($this->employee, [$this->loc['Zeta'], $this->loc['Alpha']]);
        DB::table('user_job_details')->insert(['tenant_id' => $tenantId, 'user_id' => $this->employee->id, 'type' => 'office',
            'office_branch' => $primary, 'joining_date' => now()->subYear()->toDateString()]);
        DB::table('attendance_punches')->insert(['tenant_id' => $tenantId, 'user_id' => $this->employee->id, 'date' => today()->toDateString(),
            'direction' => 'in', 'punched_at' => today()->toDateString().' 09:00:00', 'source' => 'mobile_app', 'status' => 'active', 'session_seq' => 1]);
        $this->actingAs($this->admin)->withSession(['tenant_id' => $tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function names(): string
    {
        return implode(', ', array_map(fn ($n) => AttendanceLocation::find($this->loc[$n])->name, ['Zeta', 'Alpha']));
    }

    /** @return array<string, array{0: string}> */
    public static function reports(): array
    {
        $names = ['overall', 'day', 'detail', 'hourly', 'summary', 'punches', 'shift-monthly'];

        return array_combine($names, array_map(fn ($n) => [$n], $names));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reports')]
    public function test_report_finds_the_employee_by_an_additional_location_and_lists_all(string $report): void
    {
        $range = ['start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'date' => today()->toDateString()];
        foreach (['index', 'export'] as $kind) {
            $get = function (string $location) use ($report, $kind, $range) {
                $response = $this->get(route("report.attendance.{$report}.{$kind}", $range + ['location_id' => $this->loc[$location]]))->assertOk();

                return $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
                    ? $response->streamedContent() : (string) $response->getContent();
            };
            foreach (['Zeta', 'Alpha'] as $assigned) {
                $body = $get($assigned);
                $this->assertTrue(str_contains($body, $this->employee->name), "{$report} {$kind} {$assigned}");
                $this->assertTrue(str_contains($body, $this->names()), "{$report} {$kind} {$assigned}");
            }
            $this->assertFalse(str_contains($get('Other'), $this->names()), "{$report} {$kind} other");
        }
    }

    public function test_overtime_report_uses_every_location(): void
    {
        \App\Models\OvertimeRequest::withoutEvents(fn () => \App\Models\OvertimeRequest::forceCreate(['tenant_id' => $this->employee->tenant_id, 'user_id' => $this->employee->id,
            'date' => today()->toDateString(), 'overtime_hours' => 1, 'reason' => 'x', 'status' => 'pending']));
        $url = collect(\Illuminate\Support\Facades\Route::getRoutes())->first(fn ($r) => str_ends_with((string) $r->getName(), 'overtime.monthly.index'))->getName();
        $body = fn (string $n) => (string) $this->get(route($url, ['location_id' => $this->loc[$n]]))->assertOk()->getContent();
        $this->assertTrue(str_contains($body('Alpha'), $this->names()));
        $this->assertFalse(str_contains($body('Other'), $this->names()));
    }

    public function test_location_report_counts_the_employee_once_under_the_primary(): void
    {
        $total = fn (string $n) => $this->get(route('report.attendance.branch-wise', ['location_id' => $this->loc[$n]]))
            ->assertOk()->viewData('branchStats')[$this->loc[$n]]['total_employees'];
        $this->assertSame(1, $total('Zeta'));
        $this->assertSame(0, $total('Alpha'));

        $this->get(route('report.attendance.branch-wise.detail', $this->loc['Zeta']))->assertOk()
            ->assertSee($this->names())->assertDontSee('can also use this location');
        $page = $this->get(route('report.attendance.branch-wise.detail', $this->loc['Alpha']))->assertOk()
            ->assertSee('1 more employee(s) can also use this location')->assertSee($this->employee->name);
        $this->assertSame(0, $page->viewData('stats')['total_employees']);
    }

    public function test_biometric_machine_of_an_additional_location_includes_the_employee(): void
    {
        $roster = app(BiometricRosterService::class);
        $device = fn (string $n) => BiometricDevice::create(['tenant_id' => $this->employee->tenant_id, 'serial_number' => 'T-'.uniqid(), 'name' => $n,
            'direction_mode' => 'auto', 'is_active' => true, 'auto_provision' => true, 'provision_scope' => 'branch', 'branch_id' => $this->loc[$n], 'default_privilege' => 0]);
        $state = fn ($d) => BiometricEnrollment::where('biometric_device_id', $d->id)->where('user_id', $this->employee->id)->value('sync_state');
        [$alpha, $other] = [$device('Alpha'), $device('Other')];

        $roster->rebuild($alpha);
        $roster->rebuild($other);
        $this->assertSame('pending', $state($alpha));
        $this->assertNull($state($other));

        app(EmployeeAttendanceLocations::class)->sync($this->employee, [$this->loc['Zeta'], $this->loc['Other']]);
        $roster->syncUser($this->employee);
        $this->assertSame('removing', $state($alpha));
        $this->assertSame('pending', $state($other));
    }

    public function test_an_additional_location_cannot_be_deleted_while_assigned(): void
    {
        $controller = app(AttendanceLocationController::class);
        $blocked = $controller->destroy($this->loc['Alpha']);
        $this->assertSame(422, $blocked->getStatusCode());
        $this->assertStringContainsString('Reassign 1 employee(s)', $blocked->getData()->message);
        $this->assertTrue($controller->destroy($this->loc['Other'])->getData()->success);
    }

    public function test_approval_scope_matches_any_assigned_location(): void
    {
        $matches = fn (array $scope) => (new ApprovalWorkflow(['applies_to' => $scope]))->matchesUser($this->employee->fresh());
        $this->assertTrue($matches(['attendance_locations' => [$this->loc['Zeta']]]));
        $this->assertTrue($matches(['attendance_locations' => [(string) $this->loc['Alpha'], 0]]));
        $this->assertFalse($matches(['attendance_locations' => [$this->loc['Other']]]));
        $this->assertTrue($matches(['attendance_locations' => []]));
        $this->assertFalse($matches(['attendance_locations' => [$this->loc['Alpha']], 'departments' => [999999]]));
    }

    public function test_profiles_show_every_location(): void
    {
        $this->get(route('employee.show', encrypt($this->employee->id)))->assertOk()->assertSee($this->names());
        $this->actingAs($this->employee->fresh())->get(route('my-profile.show'))->assertOk()->assertSee($this->names());
    }

    public function test_ai_api_adds_the_list_and_keeps_the_old_fields(): void
    {
        Auth::login($this->admin);
        $data = app(\App\Http\Controllers\AI\TeamController::class)->view_ai_all(\Illuminate\Http\Request::create('/x', 'GET', ['user_id' => $this->employee->id, 'per_page' => 1000]))->getData(true);
        $row = collect(\Illuminate\Support\Arr::flatten([$data['data'] ?? []], 1))->merge($data['data'] ?? [])->first(fn ($r) => is_array($r) && ($r['id'] ?? null) === $this->employee->id);
        $this->assertNotNull($row, json_encode(array_keys($data)));
        $this->assertSame(AttendanceLocation::find($this->loc['Zeta'])->name, $row['job_details']['office_branch']);
        $this->assertSame([$this->loc['Zeta'], $this->loc['Alpha']], array_column($row['job_details']['attendance_locations'], 'id'));
    }
}
