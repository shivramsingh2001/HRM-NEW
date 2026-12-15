<?php

namespace Tests\Feature;

use App\Mail\DailyAttendanceSummaryMail;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\DailySummaryEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Settings → Daily Summary Email (Phase 4): page, saving, the superadmin
 * switch staying out of the company's reach, validation, test send, access.
 * The company's settings and the log rows written here are restored / removed.
 */
class DailySummaryEmailSettingsTest extends TestCase
{
    private User $admin;
    private ?string $originalSettings;
    private \Carbon\Carbon $startedAt;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('daily_summary_mail_logs')) {
            $this->markTestSkipped('daily_summary_mail_logs not migrated on this DB.');
        }
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->originalSettings = DB::table('tenants')->where('id', $this->admin->tenant_id)->value('settings');
        $this->startedAt = now()->subSecond();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['settings' => $this->originalSettings]);
        DB::table('daily_summary_mail_logs')->where('tenant_id', $this->admin->tenant_id)->where('trigger', 'test')->delete();
        // The audit rows our saves wrote (company_settings.updated on this tenant).
        DB::table('audit_logs')->where('entity_type', 'tenants')->where('entity_id', $this->admin->tenant_id)
            ->where('created_at', '>=', $this->startedAt)->where('new_values', 'like', '%daily_summary_email%')->delete();
        parent::tearDown();
    }

    private function as(User $user)
    {
        return $this->actingAs($user)->withSession(['tenant_id' => $user->tenant_id]);
    }

    private function saved(): array
    {
        return DailySummaryEmail::settings(Tenant::query()->findOrFail($this->admin->tenant_id));
    }

    public function test_page_renders_for_admin(): void
    {
        $this->as($this->admin)->get(route('settings.daily-summary-email.index'))
            ->assertOk()->assertSee('Daily Summary Email')->assertSee('Send history')->assertSee('Send a test email');
    }

    public function test_saving_settings_keeps_the_superadmin_switch(): void
    {
        // Superadmin has switched this company off.
        $all = json_decode((string) $this->originalSettings, true) ?: [];
        $all['daily_summary_email'] = ['superadmin_enabled' => false];
        DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['settings' => json_encode($all)]);

        $this->as($this->admin)->put(route('settings.daily-summary-email.update'), [
            'enabled' => '1',
            'send_time' => '08:30',
            'extra_recipients_text' => "Owner@Example.test, ops@example.test\nowner@example.test",
            'include_absent_list' => '1',
            'superadmin_enabled' => '1', // must be ignored
        ])->assertRedirect(route('settings.daily-summary-email.index'))->assertSessionHas('success');

        $s = $this->saved();
        $this->assertFalse($s['superadmin_enabled'], 'company cannot turn the superadmin switch back on');
        $this->assertTrue($s['enabled']);
        $this->assertSame('08:30', $s['send_time']);
        $this->assertSame(['owner@example.test', 'ops@example.test'], $s['extra_recipients']);
        $this->assertTrue($s['include_absent_list']);
        $this->assertFalse($s['include_exceptions'], 'unticked box saves as off');
        $this->assertFalse($s['include_admin_hr']);

        // Other tenants.settings keys survive.
        $after = json_decode((string) DB::table('tenants')->where('id', $this->admin->tenant_id)->value('settings'), true);
        foreach (array_keys(array_diff_key($all, ['daily_summary_email' => 1])) as $key) {
            $this->assertArrayHasKey($key, $after);
        }
    }

    public function test_switching_off(): void
    {
        $this->as($this->admin)->put(route('settings.daily-summary-email.update'), ['send_time' => '09:00'])->assertSessionHas('success');

        $this->assertFalse($this->saved()['enabled']);
    }

    public function test_validation(): void
    {
        $this->as($this->admin)->put(route('settings.daily-summary-email.update'), [
            'enabled' => '1', 'send_time' => '25:99', 'extra_recipients_text' => 'not-an-email',
        ])->assertSessionHasErrors(['send_time', 'extra_recipients.0']);

        $eleven = implode("\n", array_map(fn ($i) => "p{$i}@example.test", range(1, 11)));
        $this->as($this->admin)->put(route('settings.daily-summary-email.update'), [
            'enabled' => '1', 'send_time' => '09:00', 'extra_recipients_text' => $eleven,
        ])->assertSessionHasErrors('extra_recipients');
    }

    public function test_test_send_goes_to_one_address_only(): void
    {
        $this->as($this->admin)->post(route('settings.daily-summary-email.test'), ['test_email' => 'tester@example.test'])
            ->assertRedirect();

        $log = DB::table('daily_summary_mail_logs')->where('tenant_id', $this->admin->tenant_id)->where('trigger', 'test')->first();
        $this->assertNotNull($log);
        if ($log->status === 'sent') {
            Mail::assertSent(DailyAttendanceSummaryMail::class, 1);
            Mail::assertSent(DailyAttendanceSummaryMail::class, fn ($m) => $m->hasTo('tester@example.test'));
        } else {
            $this->assertSame('skipped', $log->status); // company with no employees
            Mail::assertNothingSent();
        }
    }

    public function test_test_send_blocked_when_superadmin_switched_off(): void
    {
        $all = json_decode((string) $this->originalSettings, true) ?: [];
        $all['daily_summary_email'] = ['superadmin_enabled' => false];
        DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['settings' => json_encode($all)]);

        $this->as($this->admin)->post(route('settings.daily-summary-email.test'), ['test_email' => 'tester@example.test'])
            ->assertSessionHas('error');
        Mail::assertNothingSent();
    }

    public function test_hr_may_open_employee_may_not(): void
    {
        $hr = User::withoutGlobalScopes()->where('tenant_id', $this->admin->tenant_id)->where('role', 'hr')->where('status', 1)->first();
        if ($hr) {
            $this->as($hr)->get(route('settings.daily-summary-email.index'))->assertOk();
        }
        $employee = User::withoutGlobalScopes()->where('tenant_id', $this->admin->tenant_id)->where('role', 'employee')->where('status', 1)->first();
        if ($employee) {
            $this->assertNotSame(200, $this->as($employee)->get(route('settings.daily-summary-email.index'))->getStatusCode());
            $this->as($employee)->put(route('settings.daily-summary-email.update'), ['enabled' => '0', 'send_time' => '09:00']);
            $this->assertSame(DailySummaryEmail::settings(Tenant::query()->findOrFail($this->admin->tenant_id))['enabled'],
                DailySummaryEmail::settings(new Tenant(['settings' => json_decode((string) $this->originalSettings, true)]))['enabled']);
        }
    }
}
