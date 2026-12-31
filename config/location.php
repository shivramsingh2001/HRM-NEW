<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Where the GPS points are
    |--------------------------------------------------------------------------
    |
    | "database.table" on the same MySQL server once the points have their own
    | database (field-tracking:move-points): hrm_tracking.attendance_tracking_points.
    | Read it only through AttendanceTrackingPoint::table().
    |
    */
    'points_table' => env('LOCATION_POINTS_TABLE') ?: 'attendance_tracking_points',

    /*
    |--------------------------------------------------------------------------
    | Field GPS tracking — cadence
    |--------------------------------------------------------------------------
    |
    | ping_seconds returned to the mobile app (in /today and /track responses)
    | is the tenant's field_tracking_ping_seconds clamped to [min, max]; default
    | is used when the tenant column is 0 / null.
    |
    */
    'min_ping_seconds' => (int) env('LOCATION_MIN_PING_SECONDS', 30),
    'max_ping_seconds' => (int) env('LOCATION_MAX_PING_SECONDS', 900),
    'default_ping_seconds' => (int) env('LOCATION_DEFAULT_PING_SECONDS', 60),

    /*
    |--------------------------------------------------------------------------
    | Ingest mode
    |--------------------------------------------------------------------------
    |
    | 'single' — app posts one point per ping to /track (current behaviour).
    | 'batch'  — app buffers points and flushes to /track-batch. Flip only when
    |            the mobile build supports buffering.
    |
    */
    'mode' => env('LOCATION_TRACKING_MODE', 'single'),
    'batch_max' => (int) env('LOCATION_BATCH_MAX', 60),

    /*
    |--------------------------------------------------------------------------
    | Safety limiter
    |--------------------------------------------------------------------------
    |
    | Per-user cap on ingest requests. Set well above the real cadence — this is
    | a runaway-client guard, not a shaper.
    |
    */
    'throttle_per_minute' => (int) env('LOCATION_THROTTLE_PER_MINUTE', 40),

    /*
    |--------------------------------------------------------------------------
    | Server-side enforcement
    |--------------------------------------------------------------------------
    |
    | When true, /track and /track-batch write nothing (and tell the app to
    | stop) for employees whose location_tracking_enabled is off. Keep false
    | until the pilot app build reads location_tracking.enabled from /today.
    |
    */
    'enforce_enabled' => (bool) env('LOCATION_ENFORCE_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Async ingest (needs a running queue worker on the "attendance" queue)
    |--------------------------------------------------------------------------
    */
    'async_ingest' => (bool) env('LOCATION_ASYNC_INGEST', false),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | field-tracking:sweep-sessions deletes GPS points older than the tenant's
    | field_tracking_retention_days, never newer than retention_floor_days.
    | archive_before_prune writes each whole month to NDJSON before deleting it.
    |
    */
    'retention_floor_days' => (int) env('LOCATION_RETENTION_FLOOR_DAYS', 30),
    'archive_before_prune' => (bool) env('LOCATION_ARCHIVE_BEFORE_PRUNE', true),

    /*
    |--------------------------------------------------------------------------
    | Monthly archive (field-tracking:archive-months, needs monthly partitions)
    |--------------------------------------------------------------------------
    |
    | raw_months: full months of raw points kept in the database besides the
    | current one, for ALL companies; older months go to compressed files. Km and
    | a short route stay in attendance_tracking_daily. 0 = never (default).
    | archive_months: archive files older than this are deleted. 0 = never.
    |
    */
    'raw_months' => (int) env('LOCATION_RAW_MONTHS', 0),
    'archive_months' => (int) env('LOCATION_ARCHIVE_MONTHS', 0),

    /*
    |--------------------------------------------------------------------------
    | Late-point grace window
    |--------------------------------------------------------------------------
    |
    | trackBatch still accepts points into a session closed within this many
    | minutes of "now" (covers a buffered flush that lands just after clock-
    | out) — a point whose own track_time is after that session's ended_at is
    | still rejected regardless of this window.
    |
    */
    'late_point_grace_minutes' => (int) env('LOCATION_LATE_POINT_GRACE_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Daily summary (attendance_tracking_daily, field-tracking:summarize)
    |--------------------------------------------------------------------------
    |
    | Most points kept in the short route of one employee-day. Only the drawn
    | route: the km are always calculated from all points.
    |
    */
    'daily_route_points' => (int) env('LOCATION_DAILY_ROUTE_POINTS', 120),

];
