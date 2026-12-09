<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Audit\AuditContext;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Audit log Phase 4: activity log (views & exports — switchable per company,
 * 90-day prune), audit:prune (off by default), api / import sources.
 * Dev DB, inside a transaction that is always rolled back.
 */
class ActivityLogTest extends TestCase
{
    private User $admin;

    private User $employee;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('activity_logs') || ! AuditLogger::hasChangeColumns()) {
            $this->markTestSkipped('Run the 2026_12_09_000001 / 000003 migrations (--path) first.');
        }
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $this->admin->tenant_id;
        $this->employee = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', 1)->orderBy('id')->firstOrFail();

        DB::beginTransaction();
        DB::table('tenants')->where('id', $this->tenantId)->update(['activity_log_enabled' => 0]);
        Cache::forget("activity_log_enabled:{$this->tenantId}");
        config(['audit.activity_enabled' => true]);
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::forget('activity_log_enabled:'.($this->tenantId ?? 0));
        parent::tearDown();
    }

    private function rows()
    {
        return DB::table('activity_logs')->where('tenant_id', $this->tenantId)->where('user_id', $this->admin->id)->orderBy('id')->get();
    }

    private function switchOn(): void
    {
        $this->post(route('settings.audit-log.activity'), ['enabled' => 1])->assertRedirect();
        $this->assertSame(1, (int) DB::table('tenants')->where('id', $this->tenantId)->value('activity_log_enabled'));
    }

    public function test_nothing_is_recorded_while_the_company_switch_is_off(): void
    {
        $this->get(route('settings.audit-log.index'))->assertOk();

        $this->assertCount(0, $this->rows());
    }

    public function test_switch_on_records_page_views_and_the_switch_itself_is_audited(): void
    {
        $this->switchOn();
        $this->assertTrue(DB::table('audit_logs')->where('action', 'company_settings.updated')->where('entity_id', $this->tenantId)
            ->where('new_values', 'like', '%activity_log_enabled%')->exists());

        $this->get(route('settings.audit-log.index', ['module' => 'employee']))->assertOk();

        $row = $this->rows()->last();
        $this->assertSame('view', $row->action);
        $this->assertSame('settings.audit-log.index', $row->route_name);
        $this->assertSame(['module' => 'employee'], json_decode($row->filters, true));
        $this->assertSame('web', $row->source);
    }

    public function test_export_is_recorded_as_export(): void
    {
        $this->switchOn();
        $this->get(route('settings.audit-log.export', ['source' => 'change']))->assertOk();

        $this->assertSame('export', $this->rows()->last()->action);
    }

    public function test_ajax_calls_are_not_recorded(): void
    {
        $this->switchOn();
        $before = $this->rows()->count();
        $this->getJson(route('settings.audit-log.index'))->assertOk();
        $this->get(route('settings.audit-log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertSame($before, $this->rows()->count());
    }

    public function test_employee_profile_view_names_the_employee_and_shows_on_employee_360(): void
    {
        $this->switchOn();
        $this->get(route('employee.show', encrypt($this->employee->id)));

        $row = $this->rows()->where('route_name', 'employee.show')->last();
        $this->assertNotNull($row, 'employee.show view recorded');
        $this->assertEquals($this->employee->id, $row->subject_user_id);

        $this->get(route('employee.profile.tab', ['id' => encrypt($this->employee->id), 'tab' => 'history']))
            ->assertOk()->assertSee('Who viewed')->assertSee('Viewed · Employee Show');
        $this->get(route('settings.audit-log.index', ['source' => 'activity', 'user_id' => $this->employee->id]))
            ->assertOk()->assertSee('Viewed · Employee Show');
    }

    public function test_platform_switch_off_records_nothing(): void
    {
        $this->switchOn();
        config(['audit.activity_enabled' => false]);
        $before = $this->rows()->count();
        $this->get(route('settings.audit-log.index'))->assertOk();

        $this->assertSame($before, $this->rows()->count());
    }

    public function test_activity_prune_deletes_only_rows_past_retention(): void
    {
        $base = ['tenant_id' => $this->tenantId, 'user_id' => $this->admin->id, 'action' => 'view', 'url' => '/prune-test', 'source' => 'web'];
        $old = DB::table('activity_logs')->insertGetId($base + ['created_at' => now()->subDays(91)]);
        $new = DB::table('activity_logs')->insertGetId($base + ['created_at' => now()->subDays(89)]);

        $this->artisan('activity:prune')->assertSuccessful();

        $this->assertFalse(DB::table('activity_logs')->where('id', $old)->exists());
        $this->assertTrue(DB::table('activity_logs')->where('id', $new)->exists());
    }

    public function test_audit_prune_is_off_by_default_and_never_touches_platform_rows(): void
    {
        $row = fn (?int $tenant, int $daysAgo) => DB::table('audit_logs')->insertGetId([
            'actor_type' => 'system', 'tenant_id' => $tenant, 'action' => 'prune.test', 'created_at' => now()->subDays($daysAgo),
        ]);
        $oldTenant = $row($this->tenantId, 800);
        $oldPlatform = $row(null, 800);
        $recent = $row($this->tenantId, 10);

        config(['audit.retention_days' => 0]);
        $this->artisan('audit:prune')->assertSuccessful();
        $this->assertTrue(DB::table('audit_logs')->where('id', $oldTenant)->exists(), 'off by default');

        $this->artisan('audit:prune', ['--days' => 730])->assertSuccessful();
        $this->assertFalse(DB::table('audit_logs')->where('id', $oldTenant)->exists());
        $this->assertTrue(DB::table('audit_logs')->where('id', $oldPlatform)->exists());
        $this->assertTrue(DB::table('audit_logs')->where('id', $recent)->exists());
    }

    public function test_api_requests_are_tagged_api(): void
    {
        $this->app->instance('request', Request::create('/api/profile', 'POST'));
        $this->app->forgetScopedInstances();

        $this->assertSame('api', app(AuditContext::class)->source());
    }
}
