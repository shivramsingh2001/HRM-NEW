<?php

namespace Tests\Feature;

use App\Mail\DailyAttendanceSummaryMail;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\DailySummaryEmail;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Daily attendance summary email (Phase 2): the 7-day data, the mail's
 * sender / Reply-To / subject, the rendered table, and the admin preview page.
 */
class DailySummaryEmailTest extends TestCase
{
    private User $admin;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenant = Tenant::withoutGlobalScopes()->findOrFail($this->admin->tenant_id);
        app()->instance('current_tenant', $this->tenant);
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('current_tenant');
        parent::tearDown();
    }

    public function test_build_gives_seven_days_newest_first(): void
    {
        $last = Carbon::parse('2026-10-10');
        $data = app(DailySummaryEmail::class)->build($this->tenant, $last);

        $this->assertCount(7, $data['rows']);
        $this->assertSame('2026-10-10', $data['rows'][0]['date']);
        $this->assertSame('2026-10-04', $data['rows'][6]['date']);
        $this->assertSame('04 Oct – 10 Oct 2026', $data['period']['label']);
        $this->assertArrayNotHasKey('users', $data['rows'][0]);
        $this->assertSame('2026-10-10', $data['latest']['date']);
        $this->assertArrayHasKey('absent', $data['latest']);
        $this->assertArrayHasKey('exceptions', $data['latest']);
    }

    public function test_optional_sections_follow_the_settings(): void
    {
        $settings = ['include_absent_list' => false, 'include_exceptions' => false, 'include_branches' => false] + DailySummaryEmail::DEFAULTS;
        $data = app(DailySummaryEmail::class)->build($this->tenant, Carbon::parse('2026-10-10'), $settings);

        $this->assertArrayNotHasKey('absent', $data['latest']);
        $this->assertArrayNotHasKey('exceptions', $data['latest']);
        $this->assertArrayNotHasKey('branches', $data['latest']);
    }

    public function test_settings_default_when_nothing_saved(): void
    {
        $t = new Tenant(['settings' => ['daily_summary_email' => ['enabled' => false, 'unknown' => 1]]]);
        $s = DailySummaryEmail::settings($t);

        $this->assertFalse($s['enabled']);
        $this->assertTrue($s['superadmin_enabled']);
        $this->assertSame('09:00', $s['send_time']);
        $this->assertArrayNotHasKey('unknown', $s);
    }

    public function test_mail_sender_reply_to_subject_and_table(): void
    {
        $data = app(DailySummaryEmail::class)->build($this->tenant, Carbon::parse('2026-10-10'));
        $data['company']['email'] = 'owner@company.test';
        $mail = new DailyAttendanceSummaryMail($data);
        $env = $mail->envelope();

        $this->assertSame(config('mail.from.address'), $env->from->address);
        $this->assertSame($this->tenant->company_name.' via '.config('mail.from.name'), $env->from->name);
        $this->assertSame('owner@company.test', $env->replyTo[0]->address);
        $this->assertStringContainsString('Daily Attendance Summary – 04 Oct – 10 Oct 2026', $env->subject);

        $html = $mail->render();
        foreach (['Date', 'Total employees', 'Present', 'Half day', 'On leave', 'Week off', 'Holiday', 'Absent', '10 Oct 2026', '04 Oct 2026', '7-day average'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_no_reply_to_when_company_email_is_invalid(): void
    {
        $data = app(DailySummaryEmail::class)->build($this->tenant, Carbon::parse('2026-10-10'));
        $data['company']['email'] = 'not-an-email';

        $this->assertSame([], (new DailyAttendanceSummaryMail($data))->envelope()->replyTo);
    }

    public function test_preview_page_for_admin_only(): void
    {
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->admin->tenant_id])
            ->get(route('settings.daily-summary-email.preview', ['date' => '2026-10-10']))
            ->assertOk()->assertSee('Daily Attendance Summary')->assertSee('7-day average');

        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->admin->tenant_id])
            ->get(route('settings.daily-summary-email.preview', ['date' => Carbon::tomorrow()->toDateString()]))
            ->assertSessionHasErrors('date');

        $employee = User::withoutGlobalScopes()->where('tenant_id', $this->admin->tenant_id)->where('role', 'employee')->where('status', 1)->first();
        if ($employee) {
            $res = $this->actingAs($employee)->withSession(['tenant_id' => $employee->tenant_id])
                ->get(route('settings.daily-summary-email.preview'));
            $this->assertNotSame(200, $res->getStatusCode());
        }
    }
}
