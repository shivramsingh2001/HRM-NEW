<?php

namespace Tests\Feature;

use App\Mail\DailyAttendanceSummaryMail;
use App\Models\Tenant;
use App\Services\Attendance\DailySummaryMailer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Daily attendance summary email — Phase 3: who gets it, when, the switches,
 * the once-per-day log and the command. Mail is faked; the company's settings
 * and the log rows written here are restored / removed afterwards.
 */
class DailySummaryMailerTest extends TestCase
{
    private const DAY = '2026-10-10';

    private Tenant $tenant;
    private ?string $originalSettings;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('daily_summary_mail_logs')) {
            $this->markTestSkipped('daily_summary_mail_logs not migrated on this DB.');
        }
        $tenant = app(DailySummaryMailer::class)->activeTenants()
            ->first(fn ($t) => DB::table('users')->where('tenant_id', $t->id)->where('status', 1)->where('role', '!=', 'admin')->exists());
        if (! $tenant) {
            $this->markTestSkipped('No active company with employees on this DB.');
        }
        $this->tenant = $tenant;
        $this->originalSettings = DB::table('tenants')->where('id', $tenant->id)->value('settings');
        $this->clearLogs();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['settings' => $this->originalSettings]);
        $this->clearLogs();
        app()->forgetInstance('current_tenant');
        parent::tearDown();
    }

    private function clearLogs(): void
    {
        DB::table('daily_summary_mail_logs')->where('tenant_id', $this->tenant->id)->where('summary_date', self::DAY)->delete();
    }

    private function setOptions(array $opts): Tenant
    {
        $settings = json_decode((string) $this->originalSettings, true) ?: [];
        $settings['daily_summary_email'] = $opts;
        DB::table('tenants')->where('id', $this->tenant->id)->update(['settings' => json_encode($settings)]);

        return $this->tenant = Tenant::query()->findOrFail($this->tenant->id);
    }

    public function test_active_tenants_skip_inactive_and_expired_companies(): void
    {
        $ids = app(DailySummaryMailer::class)->activeTenants()->pluck('id')->all();
        $today = now()->toDateString();

        foreach (DB::table('tenants')->get(['id', 'status']) as $t) {
            $live = DB::table('tenant_subscriptions')->where('tenant_id', $t->id)
                ->where(fn ($q) => $q->where(fn ($a) => $a->where('status', 'active')->where(fn ($e) => $e->whereNull('end_date')->orWhereDate('end_date', '>=', $today)))
                    ->orWhere(fn ($a) => $a->where('status', 'trial')->where(fn ($e) => $e->whereNull('trial_ends_at')->orWhereDate('trial_ends_at', '>=', $today))))
                ->exists();
            $this->assertSame($t->status === 'active' && $live, in_array($t->id, $ids), "tenant {$t->id}");
        }
    }

    public function test_send_mails_each_recipient_once_and_logs_it(): void
    {
        $tenant = $this->setOptions(['extra_recipients' => ['Second@Example.test', 'bad-email', 'second@example.test']]);
        $mailer = app(DailySummaryMailer::class);
        $expected = array_values(array_unique(array_filter([strtolower((string) $tenant->email), 'second@example.test'],
            fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        $this->assertSame($expected, $mailer->recipients($tenant));

        $result = $mailer->send($tenant, Carbon::parse(self::DAY));

        $this->assertSame('sent', $result['status']);
        Mail::assertSent(DailyAttendanceSummaryMail::class, count($expected));
        Mail::assertSent(DailyAttendanceSummaryMail::class, fn ($m) => $m->hasTo('second@example.test'));
        $log = $mailer->logFor($tenant->id, self::DAY);
        $this->assertSame('sent', $log->status);
        $this->assertSame(count($expected), (int) $log->recipient_count);
        $this->assertSame(1, (int) $log->attempts);
        $this->assertFalse($mailer->needsScheduledSend($tenant, self::DAY), 'no second send for the same day');
        $this->assertFalse(app()->bound('current_tenant'), 'tenant binding restored');
    }

    public function test_switched_off_companies_are_skipped_and_retried_when_back_on(): void
    {
        $mailer = app(DailySummaryMailer::class);

        foreach ([['superadmin_enabled' => false], ['enabled' => false]] as $off) {
            $tenant = $this->setOptions($off);
            $this->assertNotNull($mailer->disabledReason($tenant));
        }
        $this->assertSame('disabled by company', $mailer->disabledReason($tenant));

        $mailer->logSkipped($tenant, self::DAY, 'disabled by company');
        $this->assertSame('skipped', $mailer->logFor($tenant->id, self::DAY)->status);
        $this->assertTrue($mailer->needsScheduledSend($tenant, self::DAY), 'a skipped day is looked at again');

        config(['daily_summary_email.enabled' => false]);
        $this->assertSame('disabled for the whole platform', $mailer->disabledReason($this->setOptions([])));
        config(['daily_summary_email.enabled' => true]);
        $this->assertNull($mailer->disabledReason($this->setOptions([])));
        Mail::assertNothingSent();
    }

    public function test_superadmin_global_switch_in_platform_settings(): void
    {
        if (! Schema::hasTable('platform_settings')) {
            $this->markTestSkipped('platform_settings not migrated on this DB.');
        }
        $mailer = app(DailySummaryMailer::class);
        $key = DailySummaryMailer::PLATFORM_KEY;
        $before = DB::table('platform_settings')->where('key', $key)->first();
        try {
            DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => json_encode(false), 'updated_at' => now()]);
            $this->assertSame('disabled for the whole platform', $mailer->disabledReason($this->setOptions([])));

            DB::table('platform_settings')->where('key', $key)->update(['value' => json_encode(true)]);
            $this->assertNull($mailer->disabledReason($this->setOptions([])));
        } finally {
            DB::table('platform_settings')->where('key', $key)->delete();
            if ($before) {
                DB::table('platform_settings')->insert((array) $before);
            }
        }
    }

    public function test_superadmin_test_request_is_sent_once_to_the_given_address(): void
    {
        DB::table('daily_summary_mail_logs')->insert([
            'tenant_id' => $this->tenant->id, 'summary_date' => self::DAY, 'trigger' => 'test', 'status' => 'requested',
            'recipients' => json_encode(['sa-test@example.test']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mailer = app(DailySummaryMailer::class);

        $done = $mailer->processRequests();

        $this->assertSame([['tenant_id' => (int) $this->tenant->id, 'status' => 'sent']], $done);
        Mail::assertSent(DailyAttendanceSummaryMail::class, 1);
        Mail::assertSent(DailyAttendanceSummaryMail::class, fn ($m) => $m->hasTo('sa-test@example.test'));
        $this->assertSame('sent', $mailer->logFor($this->tenant->id, self::DAY, 'test')->status);
        $this->assertSame([], $mailer->processRequests(), 'a request is sent only once');
        DB::table('daily_summary_mail_logs')->where('tenant_id', $this->tenant->id)->where('summary_date', self::DAY)->where('trigger', 'test')->delete();
    }

    public function test_requests_for_inactive_companies_are_never_sent(): void
    {
        $mailer = app(DailySummaryMailer::class);
        $activeIds = $mailer->activeTenants()->pluck('id')->all();
        $inactive = Tenant::query()->whereNotIn('id', $activeIds)->orderBy('id')->first();
        if (! $inactive) {
            $this->markTestSkipped('No inactive company on this DB.');
        }
        $this->assertFalse($mailer->isActiveClient($inactive));
        $this->assertTrue($mailer->isActiveClient($this->tenant));

        DB::table('daily_summary_mail_logs')->insert([
            'tenant_id' => $inactive->id, 'summary_date' => self::DAY, 'trigger' => 'test', 'status' => 'requested',
            'recipients' => json_encode(['sa-test@example.test']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $this->assertSame([['tenant_id' => (int) $inactive->id, 'status' => 'skipped']], $mailer->processRequests());
            Mail::assertNothingSent();
            $this->assertSame('company is not active', $mailer->logFor($inactive->id, self::DAY, 'test')->error);
        } finally {
            DB::table('daily_summary_mail_logs')->where('tenant_id', $inactive->id)->where('summary_date', self::DAY)->delete();
        }
    }

    public function test_only_switch_skips_are_looked_at_again(): void
    {
        $mailer = app(DailySummaryMailer::class);
        $mailer->logSkipped($this->tenant, self::DAY, 'no valid recipient email');
        $this->assertFalse($mailer->needsScheduledSend($this->tenant, self::DAY));

        $mailer->logSkipped($this->tenant, self::DAY, 'disabled by superadmin');
        $this->assertTrue($mailer->needsScheduledSend($this->tenant, self::DAY));
    }

    public function test_failed_sends_retry_up_to_the_limit(): void
    {
        $mailer = app(DailySummaryMailer::class);
        $row = ['tenant_id' => $this->tenant->id, 'summary_date' => self::DAY, 'trigger' => 'schedule', 'status' => 'failed', 'created_at' => now(), 'updated_at' => now()];

        DB::table('daily_summary_mail_logs')->insert($row + ['attempts' => 1]);
        $this->assertTrue($mailer->needsScheduledSend($this->tenant, self::DAY));

        DB::table('daily_summary_mail_logs')->where('tenant_id', $this->tenant->id)->where('summary_date', self::DAY)->update(['attempts' => 3]);
        $this->assertFalse($mailer->needsScheduledSend($this->tenant, self::DAY));
    }

    public function test_due_only_after_the_send_time_in_the_company_timezone(): void
    {
        $tenant = $this->setOptions(['send_time' => '09:00']);
        $tz = $tenant->timezone ?: config('app.timezone');
        $mailer = app(DailySummaryMailer::class);

        $this->assertFalse($mailer->isDue($tenant, Carbon::parse('2026-10-11 08:59', $tz)));
        $this->assertTrue($mailer->isDue($tenant, Carbon::parse('2026-10-11 09:00', $tz)));
        $this->assertTrue($mailer->isDue($tenant, Carbon::parse('2026-10-11 18:30', $tz)));
    }

    public function test_no_recipient_means_skipped(): void
    {
        DB::table('tenants')->where('id', $this->tenant->id)->update(['email' => '']);
        try {
            $result = app(DailySummaryMailer::class)->send(Tenant::query()->findOrFail($this->tenant->id), Carbon::parse(self::DAY));
        } finally {
            DB::table('tenants')->where('id', $this->tenant->id)->update(['email' => $this->tenant->email]);
        }

        $this->assertSame('skipped', $result['status']);
        Mail::assertNothingSent();
    }

    public function test_command_force_sends_and_dry_run_sends_nothing(): void
    {
        $this->artisan('attendance:daily-summary-mail', ['--tenant' => $this->tenant->id, '--date' => self::DAY, '--dry-run' => true])
            ->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertNull(app(DailySummaryMailer::class)->logFor($this->tenant->id, self::DAY, 'manual'));

        $this->artisan('attendance:daily-summary-mail', ['--tenant' => $this->tenant->id, '--date' => self::DAY, '--force' => true])
            ->assertSuccessful();
        Mail::assertSent(DailyAttendanceSummaryMail::class);
        $this->assertSame('sent', app(DailySummaryMailer::class)->logFor($this->tenant->id, self::DAY, 'manual')->status);
    }
}
