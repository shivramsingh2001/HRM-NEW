<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Attendance\BreakTimeService;
use App\Services\Attendance\PunchSessionCalculator;
use App\Services\FeatureService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * /team/members Break column (alternating punches): shown only when the
 * company has biometric + "Allow multiple punches" (BreakTimeService::enabledFor,
 * forced here so the test never changes the company's real settings).
 */
class TeamMembersBreakColumnTest extends TestCase
{
    private User $admin;
    private User $employee;
    private int $tenantId;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $this->admin->tenant_id;
        $this->date = Carbon::today()->subDays(2)->toDateString();
        app()->instance('current_tenant', \App\Models\Tenant::find($this->tenantId));
        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit TBreak ' . uniqid(), 'email' => 'tbreak.' . uniqid() . '@phpunit.test', 'employee_id' => 'TB' . random_int(100000, 999999),
            'password' => bcrypt('secret'), 'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
        foreach ([['in', '10:02'], ['out', '13:05'], ['in', '13:45'], ['out', '19:10']] as [$dir, $t]) {
            DB::table('attendance_punches')->insert([
                'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $this->date, 'direction' => $dir,
                'punched_at' => "{$this->date} {$t}:00", 'punched_at_utc' => "{$this->date} {$t}:00", 'source' => 'biometric',
                'method' => 'fingerprint', 'status' => 'active', 'session_seq' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        DB::table('attendance_punches')->where('user_id', $this->employee->id)->delete();
        DB::table('user_weekoffs')->where('user_id', $this->employee->id)->delete();
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        parent::tearDown();
    }

    private function gate(bool $on): void
    {
        $svc = new class(new PunchSessionCalculator(), app(FeatureService::class), $on) extends BreakTimeService {
            public function __construct(PunchSessionCalculator $s, FeatureService $f, private bool $on)
            {
                parent::__construct($s, $f);
            }

            public function enabledFor(int $tenantId): bool
            {
                return $this->on;
            }
        };
        app()->instance(BreakTimeService::class, $svc);
    }

    private function page()
    {
        return $this->actingAs($this->admin)->get(route('team.index', ['date' => $this->date, 'search' => $this->employee->name]))->assertOk();
    }

    public function test_break_column_shows_total_count_and_tooltip(): void
    {
        $this->gate(true);

        $this->page()
            ->assertSee('<th title="Time between an Out punch and the next In punch">Break</th>', false)
            ->assertSee('40 min')
            ->assertSee('1 break')
            ->assertSee('01:05 PM – 01:45 PM · 40 min');
    }

    public function test_break_column_hidden_when_gate_is_off(): void
    {
        $this->gate(false);

        $this->page()->assertDontSee('Time between an Out punch and the next In punch', false)->assertDontSee('class="brk-total"', false);
    }

    public function test_missed_punch_shows_check_punches(): void
    {
        DB::table('attendance_punches')->where('user_id', $this->employee->id)->where('punched_at', "{$this->date} 13:45:00")->delete();
        $this->gate(true);

        $this->page()->assertSee('Check punches');
    }

    public function test_an_hour_or_more_shows_as_hours(): void
    {
        // Out 13:05 → In 14:35 = 90 minutes.
        DB::table('attendance_punches')->where('user_id', $this->employee->id)->where('punched_at', "{$this->date} 13:45:00")
            ->update(['punched_at' => "{$this->date} 14:35:00", 'punched_at_utc' => "{$this->date} 14:35:00"]);
        $this->gate(true);

        $this->page()->assertSee('01:30 hours')->assertSee('01:05 PM – 02:35 PM · 01:30 hours')->assertDontSee('90 min');
    }

    public function test_an_out_without_a_next_in_is_not_a_break_yet(): void
    {
        // In 10:02, Out 13:05 and nothing after it: no break, no "On break" badge.
        DB::table('attendance_punches')->where('user_id', $this->employee->id)->where('punched_at', '>=', "{$this->date} 13:45:00")->delete();
        $this->gate(true);

        $this->page()->assertDontSee('class="brk-total"', false)->assertDontSee('On break');
    }
}
