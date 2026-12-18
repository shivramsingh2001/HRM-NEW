<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Attendance\BreakTimeService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * BreakTimeService::forUsersOnDate reads active attendance_punches of many
 * employees in one query; voided punches and other days are ignored.
 */
class BreakTimeServiceDbTest extends TestCase
{
    /** @var list<User> */
    private array $users = [];
    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        foreach ([1, 2] as $n) {
            $this->users[] = User::withoutGlobalScopes()->forceCreate([
                'name' => "PHPUnit BRK{$n} " . uniqid(), 'email' => "brk{$n}." . uniqid() . '@phpunit.test', 'employee_id' => 'BK' . random_int(100000, 999999),
                'password' => bcrypt('secret'), 'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $ids = array_map(fn ($u) => $u->id, $this->users);
        DB::table('attendance_punches')->whereIn('user_id', $ids)->delete();
        DB::table('user_weekoffs')->whereIn('user_id', $ids)->delete();
        User::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete();
        parent::tearDown();
    }

    private function punch(User $u, string $dir, string $at, string $status = 'active'): void
    {
        DB::table('attendance_punches')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $u->id, 'date' => substr($at, 0, 10), 'direction' => $dir,
            'punched_at' => $at, 'punched_at_utc' => $at, 'source' => 'biometric', 'method' => 'fingerprint',
            'status' => $status, 'session_seq' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_breaks_for_several_employees(): void
    {
        [$a, $b] = $this->users;
        foreach ([['in', '10:00'], ['out', '13:00'], ['in', '13:40'], ['out', '19:00']] as [$d, $t]) {
            $this->punch($a, $d, "2027-01-13 {$t}:00");
        }
        $this->punch($a, 'in', '2027-01-13 14:00:00', 'voided');   // voided: ignored
        $this->punch($a, 'in', '2027-01-12 10:00:00');             // other day: ignored
        foreach ([['in', '09:00'], ['out', '18:00']] as [$d, $t]) {
            $this->punch($b, $d, "2027-01-13 {$t}:00");
        }

        $r = app(BreakTimeService::class)->forUsersOnDate($this->tenantId, [$a->id, $b->id], '2027-01-13');

        $this->assertSame(40, $r[$a->id]['break_minutes']);
        $this->assertSame(1, $r[$a->id]['break_count']);
        $this->assertSame(0, $r[$b->id]['break_minutes']);
        $this->assertSame([], app(BreakTimeService::class)->forUsersOnDate($this->tenantId, [], '2027-01-13'));
    }
}
