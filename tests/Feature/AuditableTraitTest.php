<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserBankDetail;
use App\Models\UserJobDetail;
use App\Services\Audit\AuditContext;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Audit log Phase 1 + 2: the Auditable trait (on the real employee / setup /
 * module models), AuditContext actor / batch / source, the explicit logs for
 * mass writes, and the 'user' → 'tenant_user' actor fix. Runs on the dev DB inside a
 * transaction that is always rolled back.
 */
class AuditableTraitTest extends TestCase
{
    private User $admin;

    private User $employee;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        if (! AuditLogger::hasChangeColumns()) {
            $this->markTestSkipped('Run the 2026_12_09_000001 audit_logs migration (--path) first.');
        }

        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $this->admin->tenant_id;
        $employee = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', 1)
            ->whereIn('id', DB::table('user_job_details')->select('user_id'))->orderBy('id')->first();
        if (! $employee) {
            $this->markTestSkipped('Needs an active employee with job details.');
        }
        $this->employee = $employee;

        DB::beginTransaction();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function job(): UserJobDetail
    {
        return UserJobDetail::withoutGlobalScopes()->where('user_id', $this->employee->id)->firstOrFail();
    }

    /** @return \Illuminate\Support\Collection<int,object> */
    private function rows(string $table, int $id)
    {
        return DB::table('audit_logs')->where('entity_type', $table)->where('entity_id', $id)->orderBy('id')->get();
    }

    public function test_update_records_only_the_changed_field_with_before_and_after(): void
    {
        $job = $this->job();
        $from = $job->type;
        $to = $from === 'field' ? 'office' : 'field';

        $job->update(['type' => $to]);

        $rows = $this->rows('user_job_details', $job->id);
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame('employee_job.updated', $row->action);
        $this->assertSame('tenant_user', $row->actor_type);
        $this->assertEquals($this->admin->id, $row->actor_id);
        $this->assertEquals($this->tenantId, $row->tenant_id);
        $this->assertEquals($this->employee->id, $row->subject_user_id);
        $this->assertSame(['type' => $from], json_decode($row->old_values, true));
        $this->assertSame(['type' => $to], json_decode($row->new_values, true));
        $this->assertNotEmpty($row->batch_id);
        $this->assertSame('web', $row->source);
    }

    public function test_no_op_and_type_only_changes_write_nothing(): void
    {
        $job = $this->job();
        $job->update(['type' => $job->type]); // not dirty at all
        $job->touch();                        // timestamp only

        $this->assertCount(0, $this->rows('user_job_details', $job->id));
    }

    public function test_one_request_shares_a_batch_id(): void
    {
        $job = $this->job();
        $job->update(['type' => $job->type === 'field' ? 'office' : 'field']);
        $job->update(['employment_type' => 'audit-test']);

        $batches = $this->rows('user_job_details', $job->id)->pluck('batch_id')->unique();
        $this->assertCount(1, $batches);
    }

    public function test_password_is_never_stored(): void
    {
        $user = User::withoutGlobalScopes()->findOrFail($this->employee->id);
        $user->password = bcrypt('Secret#2026');
        $user->save();

        $row = $this->rows('users', $user->id)->last();
        $this->assertNotNull($row);
        $this->assertSame('employee.updated', $row->action);
        $this->assertSame(['password' => '[hidden]'], json_decode($row->new_values, true));
        $this->assertStringNotContainsString('Secret', (string) $row->old_values.$row->new_values);
        $this->assertEquals($user->id, $row->subject_user_id);
    }

    public function test_masked_fields_keep_only_last_four_digits(): void
    {
        $bank = UserBankDetail::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id,
            'account_number' => '123456789012', 'ifsc' => 'TEST0001234', 'bank_name' => 'Audit Bank',
        ]);
        $bank->update(['account_number' => '999988887777']);

        $rows = $this->rows('user_bank_details', $bank->id);
        $this->assertSame(['employee_bank.created', 'employee_bank.updated'], $rows->pluck('action')->all());
        $this->assertSame('••••9012', json_decode($rows[0]->new_values, true)['account_number']);
        $this->assertSame(['account_number' => '••••9012'], json_decode($rows[1]->old_values, true));
        $this->assertSame(['account_number' => '••••7777'], json_decode($rows[1]->new_values, true));
        $this->assertStringNotContainsString('123456789012', $rows->pluck('new_values')->implode(''));

        $bank->delete();
        $this->assertSame('employee_bank.deleted', $this->rows('user_bank_details', $bank->id)->last()->action);
    }

    public function test_impersonation_records_the_super_admin(): void
    {
        $superAdminId = (int) (DB::table('super_admins')->value('id') ?? 1);
        $session = app('session.store');
        $session->put('impersonation', ['by' => $superAdminId, 'session_id' => 0]);
        request()->setLaravelSession($session);

        $job = $this->job();
        $job->update(['type' => $job->type === 'field' ? 'office' : 'field']);

        $row = $this->rows('user_job_details', $job->id)->last();
        $this->assertSame('super_admin_impersonating', $row->actor_type);
        $this->assertEquals($superAdminId, $row->actor_id);
        $this->assertEquals($this->admin->id, $row->impersonating_user_id);
    }

    public function test_no_user_is_system_and_muted_writes_nothing(): void
    {
        auth()->logout();
        $job = $this->job();
        $job->update(['type' => $job->type === 'field' ? 'office' : 'field']);
        $this->assertSame('system', $this->rows('user_job_details', $job->id)->last()->actor_type);

        app(AuditContext::class)->withoutAuditing(fn () => $job->update(['employment_type' => 'muted']));
        $this->assertCount(1, $this->rows('user_job_details', $job->id));
    }

    public function test_import_source_and_record_meta(): void
    {
        app(AuditContext::class)->usingSource('import', fn () => app(AuditLogger::class)->record(
            'tenant_user', $this->admin->id, $this->tenantId, 'employee.imported', 'users', $this->employee->id, [], ['rows' => 1],
            ['subject_user_id' => $this->employee->id],
        ));

        $row = DB::table('audit_logs')->where('action', 'employee.imported')->orderByDesc('id')->first();
        $this->assertSame('import', $row->source);
        $this->assertEquals($this->employee->id, $row->subject_user_id);
    }

    public function test_no_code_records_the_invalid_user_actor_type(): void
    {
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "->record('user',")) {
                $bad[] = $file->getPathname();
            }
        }
        $this->assertSame([], $bad, "audit_logs.actor_type has no 'user' value — use 'tenant_user'");
    }

    // ── Phase 2: wired models + explicit logs for mass writes ──

    public function test_login_bookkeeping_on_users_writes_nothing(): void
    {
        $user = User::withoutGlobalScopes()->findOrFail($this->employee->id);
        $user->forceFill(['last_login_at' => now(), 'last_login_token' => 'tok-'.uniqid(), 'remember_token' => 'r'.uniqid()])->save();

        $this->assertCount(0, $this->rows('users', $user->id));
    }

    public function test_face_register_toggle_is_logged_for_the_employee(): void
    {
        $job = $this->job();
        $this->withSession(['tenant_id' => $this->tenantId])
            ->postJson(route('employee.toggle-face-register'), ['id' => $this->employee->id])->assertOk();

        $row = $this->rows('user_job_details', $job->id)->last();
        $this->assertSame('employee_job.updated', $row->action);
        $this->assertSame(['face_register'], array_keys(json_decode($row->new_values, true)));
        $this->assertEquals($this->employee->id, $row->subject_user_id);
    }

    public function test_branch_bulk_assign_logs_each_employee(): void
    {
        $job = $this->job();
        $branch = \App\Models\CompanyBranch::withoutGlobalScopes()->create(['tenant_id' => $this->tenantId, 'name' => 'Audit Branch '.uniqid(), 'status' => 1]);
        $this->assertSame('branch.created', DB::table('audit_logs')->where('entity_type', 'company_branches')->where('entity_id', $branch->id)->value('action'));

        $this->withSession(['tenant_id' => $this->tenantId])
            ->postJson(route('branch.assign-employees', encrypt($branch->id)), ['assign_type' => 'user', 'user_ids' => [$this->employee->id]])
            ->assertOk()->assertJson(['assigned_count' => 1]);

        $row = $this->rows('user_job_details', $job->id)->last();
        $this->assertEquals($branch->id, json_decode($row->new_values, true)['branch_id']);
        $this->assertEquals($this->employee->id, $row->subject_user_id);
    }

    public function test_reporting_head_change_is_logged(): void
    {
        $head = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('status', 1)->where('id', '!=', $this->employee->id)->orderByDesc('id')->firstOrFail();
        $helper = new class
        {
            use \App\Http\Controllers\Concerns\EmployeeFormHelpers;

            public function run(User $u, array $ids): ?int
            {
                return $this->syncReportingHeads($u, $ids);
            }
        };
        $user = User::withoutGlobalScopes()->findOrFail($this->employee->id);
        $helper->run($user, [$head->id]);
        $count = DB::table('audit_logs')->where('action', 'employee.reporting_heads_changed')->where('entity_id', $user->id)->count();
        $helper->run($user, [$head->id]); // same again → no new row

        $rows = DB::table('audit_logs')->where('action', 'employee.reporting_heads_changed')->where('entity_id', $user->id)->get();
        $this->assertCount($count, $rows);
        $this->assertSame(['reporting_heads' => [$head->id]], json_decode($rows->last()->new_values, true));
        $this->assertEquals($user->id, $rows->last()->subject_user_id);
    }

    public function test_overtime_bulk_approve_logs_each_request(): void
    {
        $id = DB::table('overtime_requests')->insertGetId([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => now()->subDay()->toDateString(),
            'overtime_hours' => 2, 'status' => 'pending', 'reason' => 'audit test', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $res = app(\App\Services\Attendance\OvertimeApprovalService::class)->bulkApprove($this->admin, $this->tenantId, [$id]);
        $this->assertSame([$id], $res['approved_ids']);

        $row = $this->rows('overtime_requests', $id)->last();
        $this->assertSame('overtime_request.bulk_approved', $row->action);
        $this->assertEquals($this->employee->id, $row->subject_user_id);
    }

    public function test_biometric_heartbeat_writes_nothing(): void
    {
        $device = \App\Models\BiometricDevice::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->first();
        if (! $device) {
            $this->markTestSkipped('No biometric device for this tenant.');
        }
        $device->update(['last_seen_at' => now(), 'last_punch_at' => now()]);

        $this->assertCount(0, $this->rows('biometric_devices', $device->id));
    }
}
