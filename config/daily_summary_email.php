<?php

/*
 * Daily attendance summary email (attendance:daily-summary-mail).
 * Per-company settings live in tenants.settings['daily_summary_email'];
 * see App\Services\Attendance\DailySummaryEmail::DEFAULTS.
 */
return [
    // Platform-wide kill switch (the superadmin panel switch is added on top in Phase 5).
    'enabled' => (bool) env('DAILY_SUMMARY_EMAIL_ENABLED', true),

    // A failed send is retried on the next scheduler runs, at most this many tries per day.
    'max_attempts' => 3,

    'max_extra_recipients' => 10,
];
