<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\Audit\AuditLogQuery;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Audit log Phase 3: Settings → Audit Log (filters, unified sources, CSV, access)
 * and Employee 360 → Change history. Dev DB, inside a transaction that is
 * always rolled back.
 */
class AuditLogPageTest extends TestCase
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
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    /** Flip Work Type through the model so the trait writes a row; returns [from, to]. */
    private function changeWorkType(): array
    {
        $job = UserJobDetail::withoutGlobalScopes()->where('user_id', $this->employee->id)->firstOrFail();
        $from = $job->type;
        $to = $from === 'field' ? 'office' : 'field';
        $job->update(['type' => $to]);

        return [$from, $to];
    }

    public function test_page_shows_the_change_with_a_readable_summary(): void
    {
        [$from, $to] = $this->changeWorkType();

        $res = $this->get(route('settings.audit-log.index', ['user_id' => $this->employee->id]))->assertOk();
        $res->assertSee('Employee · Job')->assertSee('Work Type: '.ucfirst((string) $from ?: '—').' → '.ucfirst($to), false);
        $res->assertSee($this->employee->name);
        $this->assertGreaterThanOrEqual(1, (int) $res->viewData('stats')->changes);
    }

    public function test_filters_module_event_and_source(): void
    {
        $this->changeWorkType();
        $q = app(AuditLogQuery::class);
        $count = fn (array $query) => $q->query($q->filters(new Request($query + ['user_id' => $this->employee->id]), $this->tenantId))->count();

        $this->assertGreaterThan(0, $count(['module' => 'employee_job', 'event' => 'updated', 'source' => 'change']));
        $this->assertSame(0, $count(['module' => 'employee_job', 'event' => 'deleted']));
        $this->assertSame(0, $count(['module' => 'employee_job', 'source' => 'shift']));
        $this->assertGreaterThan(0, $count(['search' => 'employee_job']));
    }

    public function test_unified_view_includes_attendance_and_shift_logs(): void
    {
        DB::table('shift_change_logs')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => today()->toDateString(), 'is_additional' => 0,
            'from_shift_id' => null, 'to_shift_id' => null, 'change_type' => 'assign', 'source' => 'roster', 'actor_id' => $this->admin->id,
            'actor_role' => 'admin', 'reason' => 'audit page test', 'channel' => 'web', 'created_at' => now(),
        ]);
        $q = app(AuditLogQuery::class);
        $rows = $q->query($q->filters(new Request(['source' => 'shift', 'user_id' => $this->employee->id, 'search' => 'audit page test']), $this->tenantId))->get();

        $this->assertCount(1, $rows);
        $this->assertSame('shift.assign', $rows[0]->action);
        $this->assertEquals($this->admin->id, $rows[0]->actor_user_id);
    }

    public function test_other_companies_rows_never_show(): void
    {
        $other = (int) DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id');
        if (! $other) {
            $this->markTestSkipped('Needs a second tenant.');
        }
        app(AuditLogger::class)->record('system', null, $other, 'employee_job.updated', 'user_job_details', 999999, ['type' => 'office'], ['type' => 'zz-other-tenant']);

        $this->get(route('settings.audit-log.index', ['search' => 'zz-other-tenant']))->assertOk()->assertViewHas('page', fn ($p) => $p->total() === 0);
    }

    public function test_csv_export_streams_rows_and_is_itself_logged(): void
    {
        [, $to] = $this->changeWorkType();

        $res = $this->get(route('settings.audit-log.export', ['user_id' => $this->employee->id, 'module' => 'employee_job']))->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('All changes (before → after)', $csv);
        $this->assertStringContainsString('Work Type:', $csv);
        $this->assertStringContainsString(ucfirst($to), $csv);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'audit_log.exported')->where('actor_id', $this->admin->id)->exists());
    }

    public function test_an_employee_cannot_open_it(): void
    {
        $this->actingAs($this->employee)->get(route('settings.audit-log.index'))->assertStatus(403);
    }

    public function test_employee_360_change_history_tab(): void
    {
        $this->changeWorkType();

        $this->get(route('employee.profile.tab', ['id' => encrypt($this->employee->id), 'tab' => 'history']))
            ->assertOk()->assertSee('Change history')->assertSee('Work Type')->assertSee('Open in Audit Log');
    }
}
