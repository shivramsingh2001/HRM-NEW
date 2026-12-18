<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Attendance;
use App\Models\BiometricDevice;
use App\Models\BiometricEnrollment;
use App\Models\BiometricPunch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Terminal on "auto" + Allow multiple punches = alternating In → Out → In …
 * An In left open on an earlier day (forgot the last Out, auto clock-out not
 * run yet) must not turn the next day's first punch into an Out: the old
 * session is closed and the new punch is an In.
 */
class BiometricAlternatingCarryOverTest extends TestCase
{
    private int $tenantId;
    private User $employee;
    private BiometricDevice $device;
    private string $secret;
    private $multiPunchFlag;
    private string $day1;
    private string $day2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) DB::table('users')->whereNotNull('tenant_id')->value('tenant_id');
        $this->multiPunchFlag = DB::table('tenants')->where('id', $this->tenantId)->value('allow_multiple_punches');
        DB::table('tenants')->where('id', $this->tenantId)->update(['allow_multiple_punches' => 1]);
        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'Alt Temp', 'email' => 'alt.' . uniqid() . '@phpunit.test', 'employee_id' => 'AL' . random_int(100000, 999999),
            'password' => bcrypt('x'), 'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
        $this->secret = ApiClient::issue($this->tenantId, 'phpunit biometric alt ' . uniqid(), ['biometric:write', 'biometric:read'])['secret'];
        $this->device = BiometricDevice::create([
            'tenant_id' => $this->tenantId, 'serial_number' => 'PHPUNIT-ALT-' . uniqid(), 'name' => 'phpunit alt gate',
            'direction_mode' => 'auto', 'is_active' => true,
        ]);
        BiometricEnrollment::create([
            'tenant_id' => $this->tenantId, 'biometric_device_id' => $this->device->id, 'enroll_no' => '2001', 'user_id' => $this->employee->id,
        ]);
        $this->day1 = Carbon::today()->subDays(5)->toDateString();
        $this->day2 = Carbon::today()->subDays(4)->toDateString();
    }

    protected function tearDown(): void
    {
        BiometricPunch::where('biometric_device_id', $this->device->id)->delete();
        BiometricEnrollment::where('biometric_device_id', $this->device->id)->delete();
        $this->device->delete();
        DB::table('webhook_deliveries')->where('event', 'like', 'biometric%')->delete();
        BiometricEnrollment::where('user_id', $this->employee->id)->delete();
        DB::table('attendance_punches')->where('user_id', $this->employee->id)->delete();
        Attendance::withoutGlobalScopes()->where('user_id', $this->employee->id)->delete();
        DB::table('attendance_logs')->where('user_id', $this->employee->id)->delete();
        DB::table('user_weekoffs')->where('user_id', $this->employee->id)->delete();
        DB::table('user_shifts')->where('user_id', $this->employee->id)->delete();
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        DB::table('tenants')->where('id', $this->tenantId)->update(['allow_multiple_punches' => $this->multiPunchFlag]);
        parent::tearDown();
    }

    /** Punches with no direction from the terminal: "auto" decides. */
    private function punch(string $date, string $time): void
    {
        $this->withHeaders(['Authorization' => "Bearer {$this->secret}", 'Idempotency-Key' => 'ALT-' . uniqid()])
            ->postJson('/api/v1/biometric/punches', [
                'device_serial' => $this->device->serial_number,
                'punches' => [['enroll_no' => '2001', 'punched_at' => "{$date}T{$time}:00+05:30", 'raw_verify_mode' => 1]],
            ])->assertOk();
    }

    /** @return list<string> "date direction HH:MM" of the employee's active punches */
    private function punches(): array
    {
        return DB::table('attendance_punches')->where('user_id', $this->employee->id)->where('status', 'active')
            ->orderBy('punched_at')->get(['date', 'direction', 'punched_at'])
            ->map(fn ($p) => substr((string) $p->date, 0, 10) . ' ' . $p->direction . ' ' . substr((string) $p->punched_at, 11, 5))->all();
    }

    public function test_same_day_punches_alternate(): void
    {
        foreach (['10:00', '13:00', '13:40', '19:00'] as $t) {
            $this->punch($this->day1, $t);
        }

        $this->assertSame([
            "{$this->day1} in 10:00", "{$this->day1} out 13:00", "{$this->day1} in 13:40", "{$this->day1} out 19:00",
        ], $this->punches());
    }

    public function test_forgotten_out_does_not_flip_next_days_first_punch(): void
    {
        // day 1: In, Out, then an In that is never closed (e.g. a stray tap on the way out)
        foreach (['09:00', '18:00', '18:30'] as $t) {
            $this->punch($this->day1, $t);
        }
        // day 2, ~14.5 h later (before the 15 h auto clock-out would run)
        $this->punch($this->day2, '09:00');
        $this->punch($this->day2, '18:00');

        $rows = $this->punches();
        $day2 = array_values(array_filter($rows, fn ($r) => str_starts_with($r, $this->day2)));

        $this->assertSame(["{$this->day2} in 09:00", "{$this->day2} out 18:00"], $day2);
        // day 1's forgotten session got an Out (auto clock-out), still dated day 1
        $day1 = array_values(array_filter($rows, fn ($r) => str_starts_with($r, $this->day1)));
        $this->assertCount(4, $day1);
        $this->assertStringContainsString(' out ', $day1[3]);
        $this->assertTrue(DB::table('attendance_punches')->where('user_id', $this->employee->id)->where('method', 'auto_clockout')->exists());
    }

    public function test_forgotten_session_closes_at_that_days_shift_end(): void
    {
        $shiftId = (int) DB::table('tenants')->where('id', $this->tenantId)->value('default_shift_id');
        $shift = $shiftId ? DB::table('shifts')->where('id', $shiftId)->first() : null;
        if (! $shift || $shift->is_overnight || substr((string) $shift->end_time, 0, 5) <= '18:30') {
            $this->markTestSkipped('needs a day shift ending after 18:30 on the dev tenant');
        }
        DB::table('user_shifts')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'shift_id' => $shiftId, 'date' => $this->day1,
            'is_additional' => 0, 'status' => 'upcoming', 'created_by' => $this->employee->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['10:00', '18:00', '18:30'] as $t) {
            $this->punch($this->day1, $t);
        }
        $this->punch($this->day2, '09:00');

        $auto = DB::table('attendance_punches')->where('user_id', $this->employee->id)->where('method', 'auto_clockout')->first();
        $this->assertNotNull($auto);
        $this->assertSame($this->day1 . ' ' . substr((string) $shift->end_time, 0, 5), substr((string) $auto->punched_at, 0, 16));
        $this->assertContains("{$this->day2} in 09:00", $this->punches());
    }
}
