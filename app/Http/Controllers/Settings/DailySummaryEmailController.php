<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\PreviewDailySummaryEmailRequest;
use App\Http\Requests\SendTestDailySummaryEmailRequest;
use App\Http\Requests\UpdateDailySummaryEmailRequest;
use App\Mail\DailyAttendanceSummaryMail;
use App\Models\Tenant;
use App\Services\Attendance\DailySummaryEmail;
use App\Services\Attendance\DailySummaryMailer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Settings → Daily Summary Email (Admin / HR): the company's switch, send
 * time, extra recipients and optional sections (tenants.settings
 * ['daily_summary_email']), a test send, a preview with live data and the
 * send history (daily_summary_mail_logs). The superadmin's per-company switch
 * is shown here but only the superadmin panel can change it.
 */
class DailySummaryEmailController extends Controller
{
    public function index(DailySummaryMailer $mailer)
    {
        $tenant = $this->tenant();

        return view('client.settings.daily-summary-email', [
            'tenant' => $tenant,
            'settings' => DailySummaryEmail::settings($tenant),
            'blockedReason' => $mailer->disabledReason($tenant),
            'recipients' => $mailer->recipients($tenant),
            'nextSendAt' => $mailer->nextSendAt($tenant),
            'history' => $mailer->history($tenant->id),
            'maxExtra' => (int) config('daily_summary_email.max_extra_recipients', 10),
        ]);
    }

    public function update(UpdateDailySummaryEmailRequest $request)
    {
        DailySummaryEmail::saveCompanySettings($this->tenant(), $request->validated());

        return redirect()->route('settings.daily-summary-email.index')->with('success', 'Daily summary email settings saved.');
    }

    /** Send today's email (month to date) now to one address (logged as trigger "test"). */
    public function test(SendTestDailySummaryEmailRequest $request, DailySummaryMailer $mailer)
    {
        $tenant = $this->tenant();
        if (! $mailer->isActiveClient($tenant)) {
            return back()->with('error', 'Test email not sent — your subscription is not active. The daily summary is sent only to active companies.');
        }
        $reason = $mailer->disabledReason($tenant);
        if ($reason && $reason !== 'disabled by company') {
            return back()->with('error', "Test email not sent — the daily summary email is {$reason}.");
        }

        $result = $mailer->send($tenant, null, 'test', [strtolower((string) $request->validated('test_email'))]);

        return back()->with(
            $result['status'] === 'sent' ? 'success' : 'error',
            $result['status'] === 'sent'
                ? 'Test email sent to '.$request->validated('test_email').'.'
                : 'Test email not sent: '.($result['error'] ?: $result['status']).'.',
        );
    }

    /** GET ?date=Y-m-d — the email as it would be sent (default: today, month to date). */
    public function preview(PreviewDailySummaryEmailRequest $request, DailySummaryEmail $builder): DailyAttendanceSummaryMail
    {
        $tenant = $this->tenant();
        $lastDay = $request->filled('date') ? Carbon::parse($request->input('date')) : DailySummaryEmail::defaultLastDay($tenant);

        return new DailyAttendanceSummaryMail($builder->build($tenant, $lastDay));
    }

    private function tenant(): Tenant
    {
        return Tenant::findOrFail(Auth::user()->tenant_id);
    }
}
