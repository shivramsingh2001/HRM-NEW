<?php

namespace Tests\Feature\Attendance;

use App\Http\Controllers\Api\Attendance\ClockController;
use App\Models\AttendanceLocation;
use App\Models\AttendancePunch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\EmployeeAttendanceLocations;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Where an office employee may clock in / out from the app: any location, one
 * location, or any of several. Real controller, shared dev DB, rolled back.
 *
 * Points are on one meridian: 0.001° latitude ≈ 111 m.
 */
class ClockLocationCheckTest extends TestCase
{
    private const LAT = 10.0;

    private const LONG = 20.0;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        $this->employee = User::withoutGlobalScopes()->where('status', 1)->where('role', 'employee')
            ->whereHas('jobDetails', fn ($q) => $q->withoutGlobalScopes()->where('attendance_type', '!=', 'biometric_only'))->firstOrFail();
        app()->instance('current_tenant', Tenant::findOrFail($this->employee->tenant_id));
        Auth::login($this->employee);
        DB::table('user_job_details')->where('user_id', $this->employee->id)->update(['type' => 'office']);
        // Only the locations a test creates may match.
        DB::table('attendance_locations')->where('tenant_id', $this->employee->tenant_id)->update(['status' => 0]);
        Carbon::setTestNow('2020-02-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::rollBack();
        parent::tearDown();
    }

    /** A location $north metres north of the base point. */
    private function location(string $name, float $north = 0, array $extra = []): int
    {
        return AttendanceLocation::create($extra + [
            'tenant_id' => $this->employee->tenant_id, 'name' => $name, 'status' => 1, 'radius' => 50, 'geofence_enabled' => true,
            'latitude' => self::LAT + $north / 111194.93, 'longitude' => self::LONG,
        ])->id;
    }

    private function assign(array $ids): void
    {
        $primary = app(EmployeeAttendanceLocations::class)->sync($this->employee, $ids);
        DB::table('user_job_details')->where('user_id', $this->employee->id)->update(['office_branch' => $primary]);
    }

    /** @return array{0: bool, 1: string} */
    private function clock(string $direction, float $north): array
    {
        $response = app(ClockController::class)->{$direction === 'in' ? 'clockIn' : 'clockOut'}(Request::create('/x', 'POST', [
            'lat' => self::LAT + $north / 111194.93, 'long' => self::LONG, 'address' => 'Test address',
        ]));
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $data = $response->getData(true);

        return [$data['status'], $data['message']];
    }

    private function lastPunch(): AttendancePunch
    {
        return AttendancePunch::withoutGlobalScopes()->where('user_id', $this->employee->id)->orderByDesc('id')->firstOrFail();
    }

    private function assertPunch(string $direction, float $north, ?int $location, ?float $distance): void
    {
        Carbon::setTestNow(Carbon::now()->addHours(2));
        [$ok, $message] = $this->clock($direction, $north);
        $this->assertTrue($ok, $message);
        $punch = $this->lastPunch();
        $this->assertSame($direction, $punch->direction);
        $this->assertSame($location, $punch->attendance_location_id === null ? null : (int) $punch->attendance_location_id);
        $distance === null ? $this->assertNull($punch->distance_meters) : $this->assertEqualsWithDelta($distance, (float) $punch->distance_meters, 1.0);
    }

    private function assertRefused(string $direction, float $north, string $message, string $reason): void
    {
        $this->assertSame([false, $message], $this->clock($direction, $north));
        $log = DB::table('attendance_logs')->where('user_id', $this->employee->id)->orderByDesc('id')->first();
        $this->assertStringContainsString($reason, json_encode($log));
    }

    // ---- unchanged behaviour: any location, one location

    public function test_any_location_uses_the_nearest_one_in_range(): void
    {
        $far = $this->location('Far', 40);
        $near = $this->location('Near', 10);
        $this->assign([]);

        $refused = fn ($d) => "You are not within the allowed radius of any branch. Please move closer to your office location to clock {$d}.";
        $this->assertRefused('in', 5000, $refused('in'), 'no_branch_in_range');
        $this->assertPunch('in', 0, $near, 10);
        $this->assertRefused('out', 5000, $refused('out'), 'no_branch_in_range');
        $this->assertPunch('out', 50, $far, 10);
    }

    public function test_any_location_is_not_checked_when_the_company_has_no_geofenced_location(): void
    {
        $this->location('Open', 0, ['geofence_enabled' => false]);
        $this->assign([]);
        $this->assertPunch('in', 5000, null, null);
        $this->assertPunch('out', 5000, null, null);
    }

    public function test_one_location_is_the_only_one_allowed(): void
    {
        $office = $this->location('Office');
        $this->location('Other', 1000);
        $this->assign([$office]);

        $refused = fn ($d) => "You are 1000 meters away from your assigned branch 'Office'. Maximum allowed distance for clock {$d} is 50 meters. Please move closer to the office to clock {$d}.";
        $this->assertRefused('in', 1000, $refused('in'), 'location_out_of_bounds');
        $this->assertPunch('in', 30, $office, 30);
        $this->assertRefused('out', 1000, $refused('out'), 'location_out_of_bounds');
        $this->assertPunch('out', 0, $office, 0);
    }

    public function test_one_location_with_geofencing_off_allows_any_place(): void
    {
        $open = $this->location('Open', 0, ['geofence_enabled' => false]);
        $this->assign([$open]);
        $this->assertPunch('in', 5000, $open, null);
        $this->assertPunch('out', 9000, $open, null);
    }

    public function test_one_location_without_coordinates_is_refused(): void
    {
        $this->assign([$this->location('Blank', 0, ['latitude' => null, 'longitude' => null])]);
        $this->assertRefused('in', 0, 'Attendance location coordinates not configured. Please contact admin.', 'branch_coordinates_missing');
    }

    public function test_one_inactive_location_still_works(): void
    {
        $old = $this->location('Old', 0, ['status' => 0]);
        $this->assign([$old]);
        $this->assertPunch('in', 0, $old, 0);
    }

    public function test_field_employees_are_not_checked(): void
    {
        $this->assign([$this->location('Office')]);
        DB::table('user_job_details')->where('user_id', $this->employee->id)->update(['type' => 'field']);
        $this->assertPunch('in', 5000, null, null);
        $this->assertPunch('out', 5000, null, null);
    }

    // ---- several locations

    public function test_several_locations_clock_in_at_one_and_out_at_another(): void
    {
        $noida = $this->location('Noida');
        $delhi = $this->location('Delhi', 2000);
        $this->location('Not assigned', 4000);
        $this->assign([$noida, $delhi]);

        $this->assertPunch('in', 2010, $delhi, 10);
        $this->assertRefused('out', 4000, "You are 2000 meters away from your nearest assigned location 'Delhi'. Maximum allowed distance for clock out is 50 meters. Please move closer to the office to clock out.", 'location_out_of_bounds');
        $this->assertPunch('out', 20, $noida, 20);
    }

    public function test_several_locations_outside_all_names_the_nearest(): void
    {
        $this->assign([$this->location('Noida'), $this->location('Delhi', 2000, ['radius' => 80])]);
        $this->assertRefused('in', 1760, "You are 240 meters away from your nearest assigned location 'Delhi'. Maximum allowed distance for clock in is 80 meters. Please move closer to the office to clock in.", 'location_out_of_bounds');
        $this->assertSame(0, AttendancePunch::withoutGlobalScopes()->where('user_id', $this->employee->id)->where('date', '2020-02-10')->count());
    }

    public function test_overlapping_locations_save_the_nearest_not_the_primary(): void
    {
        $primary = $this->location('Primary', 0, ['radius' => 200]);
        $second = $this->location('Second', 100, ['radius' => 200]);
        $this->assign([$primary, $second]);
        $this->assertPunch('in', 90, $second, 10);
        $this->assertPunch('out', 10, $primary, 10);
    }

    public function test_a_nearer_location_out_of_range_does_not_hide_a_wider_one(): void
    {
        $small = $this->location('Small', 0, ['radius' => 20]);
        $wide = $this->location('Wide', 300, ['radius' => 400]);
        $this->assign([$small, $wide]);
        $this->assertPunch('in', 100, $wide, 200);
    }

    public function test_several_with_one_geofence_off_or_without_coordinates(): void
    {
        $office = $this->location('Office');
        $open = $this->location('Open', 0, ['geofence_enabled' => false]);
        $blank = $this->location('Blank', 0, ['latitude' => null, 'longitude' => null]);

        $this->assign([$open, $office]);
        $this->assertPunch('in', 10, $office, 10); // standing at a checked location wins
        $this->assertPunch('out', 5000, $open, null);

        $this->assign([$blank, $office]);
        [$ok, $message] = $this->clock('in', 5000);
        $this->assertFalse($ok);
        $this->assertStringContainsString("'Office'", $message);
    }

    public function test_office_branch_still_limits_an_employee_without_a_location_list(): void
    {
        $office = $this->location('Office');
        $this->assign([]);
        DB::table('user_job_details')->where('user_id', $this->employee->id)->update(['office_branch' => $office]);
        [$ok] = $this->clock('in', 5000);
        $this->assertFalse($ok);
        $this->assertPunch('in', 0, $office, 0);
    }
}
