<?php

namespace Tests\Feature;

use App\Console\Commands\CreditMonthlyLeaves;
use App\Console\Commands\CreditWeeklyLeaves;
use App\Console\Commands\CreditYearlyLeaves;
use App\Models\User;
use App\Models\UserJobDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Automatic leave credit follows the employee's assigned leave types only
 * (2026-12-14): an employee with none assigned gets nothing — it used to fall
 * back to every active leave type of the company. Shared dev DB — throwaway rows.
 */
class LeaveCreditAssignedOnlyTest extends TestCase
{
    private const TENANT = 7;

    private array $users = [];

    protected function tearDown(): void
    {
        DB::table('user_job_details')->whereIn('user_id', $this->users)->delete();
        User::withoutGlobalScopes()->whereIn('id', $this->users)->forceDelete();
        parent::tearDown();
    }

    private function employee(?string $leaveAssigned): User
    {
        $u = User::withoutGlobalScopes()->forceCreate([
            'name' => 'LeaveCredit test', 'email' => 'lc.' . uniqid() . '@phpunit.test', 'password' => bcrypt('x'),
            'employee_id' => 'LC' . random_int(100000, 999999), 'role' => 'employee', 'status' => 1,
            'tenant_id' => self::TENANT, 'last_login_token' => Str::random(40),
        ]);
        $this->users[] = $u->id;
        DB::table('user_job_details')->insert(['tenant_id' => self::TENANT, 'user_id' => $u->id, 'leave_assigned' => $leaveAssigned]);

        return $u;
    }

    /** @return int[] what the credit job would credit for this employee */
    private function lookup(string $command, User $user): array
    {
        $method = new \ReflectionMethod($command, 'getUserAssignedLeaveTypes');
        $method->setAccessible(true);

        return array_map('intval', $method->invoke(app($command), $user, self::TENANT));
    }

    public function test_no_leave_types_assigned_means_no_automatic_credit(): void
    {
        foreach ([null, '[]', '{"leave_types":[]}'] as $nothing) {
            $user = $this->employee($nothing);
            foreach ([CreditWeeklyLeaves::class, CreditMonthlyLeaves::class, CreditYearlyLeaves::class] as $command) {
                $this->assertSame([], $this->lookup($command, $user), class_basename($command) . ' with leave_assigned=' . var_export($nothing, true));
            }
        }
    }

    public function test_assigned_types_are_still_credited(): void
    {
        $user = $this->employee('[34,49]');
        foreach ([CreditWeeklyLeaves::class, CreditMonthlyLeaves::class, CreditYearlyLeaves::class] as $command) {
            $this->assertEqualsCanonicalizing([34, 49], $this->lookup($command, $user));
        }
    }

    public function test_job_detail_reads_both_assignment_formats(): void
    {
        $this->assertSame([3, 5], (new UserJobDetail(['leave_assigned' => '[3,5,"5"]']))->assignedLeaveTypeIds());
        $this->assertSame([7], (new UserJobDetail(['leave_assigned' => '{"leave_types":[7]}']))->assignedLeaveTypeIds());
        $this->assertSame([], (new UserJobDetail(['leave_assigned' => null]))->assignedLeaveTypeIds());
        $this->assertSame([], (new UserJobDetail(['leave_assigned' => 'not json']))->assignedLeaveTypeIds());
    }
}
