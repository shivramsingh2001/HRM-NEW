# Attendance, Travel Requests & Overtime API

Covers GPS-based clock-in/out, attendance history, live location tracking, attendance regularization, travel/WFH requests, and overtime requests — all part of the mobile/legacy JSON API (`routes/api.php`), consumed by the Flutter app. Base URL: `https://hrms.shurttech.com`.

**Auth for every endpoint in this module:** JWT bearer token AND a matching `Device-Token` header (single-device-login enforcement). Tenant is resolved solely from the JWT user's `tenant_id` — never from a client-supplied header on these routes.

- `Authorization: Bearer <jwt>` — required. Missing/invalid/expired/blacklisted token → `401 {"message":"Unauthenticated."}`
- `Device-Token: <token>` — required, must equal `users.last_login_token` (set at login). Mismatch → `401 {"status":false,"message":"Your account is logged in on another device. Please login again."}`

This API has **no fixed response envelope** — every controller returns its own ad hoc JSON shape (`status` or `success` boolean, `message`, sometimes `data`). Shapes below are taken verbatim from the controller code, not normalized.

Common 500 body across this module: `{"status": false, "message": "An error occured. Please try again later."}` (or `{"success": false, "message": "..."}` — varies by action; the exact key is called out per endpoint).

---

## Attendance

Controller: `app/Http/Controllers/Api/Attendance/AttendanceController.php`

### POST /api/user/attendance/clock-in
**Purpose:** Record a GPS-verified clock-in for the current user, starting an attendance punch session.
**Auth:** JWT + Device-Token.
**Tenant scope:** Current user's tenant.
**Permission/role required:** None (any authenticated employee).
**Headers:** `Authorization`, `Device-Token`, `Content-Type: application/json`.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `lat` | numeric | Yes | Latitude. |
| `long` | numeric | Yes | Longitude. |
| `address` | string | Yes | 5–255 chars, reverse-geocoded address shown in logs/UI. |
| `battery_per` | any | No | Device battery percentage, stored as-is. |
| `device_id` | string | No | |
| `wifi_ssid` | string | No | |
| `network_type` | string | No | |

**File uploads:** None.

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/user/attendance/clock-in \
  -H "Authorization: Bearer <jwt>" \
  -H "Device-Token: <device-token>" \
  -H "Content-Type: application/json" \
  -d '{"lat":28.6139,"long":77.2090,"address":"Connaught Place, New Delhi","battery_per":82,"device_id":"pixel-7","network_type":"wifi"}'
```

**Success response — `200`:**
```json
{
  "status": true,
  "message": "Clock-In successful.",
  "tracking_enabled": true,
  "next_ping_seconds": 60,
  "shift": {"user_shift_id": 812, "shift_id": 3, "name": "General Shift", "start_time": "09:30 AM", "end_time": "06:30 PM", "is_additional": false}
}
```
(`shift` — added 2026-10-02 — is the shift this clock-in counted for; `null` for a company on one fixed shift or when no shift applies.)

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Employee's attendance type is **Biometric** (`biometric_only`) and the tenant has `attendance_biometric` — checked before validation | `{"status": false, "message": "Your attendance is recorded by the biometric machine. Punch in/out from the app is disabled."}` |
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | User record not found | `{"status": false, "message": "User not found."}` |
| 200 | Not within radius of any branch | `{"status": false, "message": "You are not within the allowed radius of any branch. Please move closer to your office location to clock in."}` |
| 200 | Assigned branch missing/unconfigured | `{"status": false, "message": "Branch not configured. Please contact admin."}` or `"Attendance location coordinates not configured. Please contact admin."` |
| 200 | Outside assigned-branch radius | `{"status": false, "message": "You are {distance} meters away from your assigned branch '{name}'. Maximum allowed distance for clock in is {radius} meters. Please move closer to the office to clock in."}` |
| 200 | Outside all of several assigned locations | `{"status": false, "message": "You are {distance} meters away from your nearest assigned location '{name}'. Maximum allowed distance for clock in is {radius} meters. Please move closer to the office to clock in."}` |
| 200 | Already an open punch session | `{"status": false, "message": "<OpenPunchSessionException message>"}` |
| 200 | Attendance period locked (payroll closed) | `{"status": false, "message": "<PeriodLockedException message>"}` |
| 500 | Punch-capture service threw, or unhandled exception | `{"status": false, "message": "Clock-in failed: ..."}` or generic 500 body |

**Special behavior / notes:**
- Attendance type **Biometric** (`user_job_details.attendance_type = biometric_only`, added 2026-10-04): punches come only from the biometric terminal, so app clock-in/out is refused (logged in `attendance_logs` with reason `biometric_only`). Enforced only while the tenant has the `attendance_biometric` feature — if the add-on is removed the employee can punch from the app again. Login, history, leave, regularization etc. are unaffected.
- Geofencing (only when `job_details.type == 'office'`): with no assigned location, the nearest active + geofenced `AttendanceLocation` within its radius (default 50m) is used, or no check if the company has none; with one or more assigned locations (`user_attendance_locations`, 2026-12-28) the employee must be inside **any** of them, and clock-out may be at a different one than clock-in. An assigned location with geofencing off allows any place.
- Geofencing/location check is **skipped entirely** if the user has an `APPROVED` travel/WFH `Request` covering the attendance date (`hasApprovedRequest`).
- Night-shift aware: the actual "attendance date" used is resolved by `AttendanceCalculator::resolveAttendanceDate()`, which can roll back to the previous calendar day for overnight shifts (a shift's `is_overnight` flag decides).
- Multi-shift (2026-10-02): for an employee with a 2nd+ ("additional") shift that day or a day either side, the clock-in is matched to the shift whose window `[start − 2h, end)` contains it and takes that shift's date. After finishing one shift, a clock-in for another shift not yet started that day is accepted even when the company does not allow multiple punches.
- On success, also starts/updates a `TrackingSessionService` session and ingests one field-tracking GPS point; triggers a push notification (`AttendanceNotificationService::notifyClockIn`) — notification failures are swallowed and logged, never surfaced to the client.
- `tracking_enabled`/`next_ping_seconds` in the response tell the mobile app whether to run the background GPS tracker and at what interval (from `FieldTrackingService::resolveForUser`).
- Every attempt (success or failure) writes an `AttendanceLog` audit row with device/network/GPS metadata.

---

### POST /api/user/attendance/clock-out
**Purpose:** Record GPS-verified clock-out, closing the day's open punch session.
**Auth:** JWT + Device-Token. **Tenant scope:** current user. **Permission:** none.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `lat` | numeric | Yes | |
| `long` | numeric | Yes | |
| `address` | string | Yes | 5–255 chars |
| `accuracy` | numeric | No | 0–100 |
| `battery_per` | any | No | |
| `device_id` | string | No | |
| `wifi_ssid` | string | No | |
| `network_type` | string | No | |

**File uploads:** None.

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/user/attendance/clock-out \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" -H "Content-Type: application/json" \
  -d '{"lat":28.6139,"long":77.2090,"address":"Connaught Place, New Delhi","accuracy":12.5}'
```

**Success response — `200`:**
```json
{
  "status": true,
  "message": "Clock-Out successfully.",
  "data": {
    "clock_out_time": "2026-09-28 18:32:10",
    "total_hours": "8.53",
    "worked_hours": 8.53,
    "attendance_status": "Present",
    "shift_status": "complete",
    "shift": {"user_shift_id": 812, "shift_id": 3, "name": "General Shift", "start_time": "09:30 AM", "end_time": "06:30 PM", "is_additional": false}
  },
  "tracking_enabled": false,
  "next_ping_seconds": 0
}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Biometric-only employee (same check as clock-in) | `{"status": false, "message": "Your attendance is recorded by the biometric machine. Punch in/out from the app is disabled."}` |
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | No open check-in found (today or yesterday, night-shift aware) | `{"status": false, "message": "You have not checked in for any active shift."}` |
| 200 | Already checked out | `{"status": false, "message": "You have already checked out for this shift."}` |
| 200 | User not found | `{"status": false, "message": "User not found."}` |
| 200 | Same branch/geofence failures as clock-in (message text says "clock out") | see clock-in table |
| 200 | `NoOpenPunchSessionException` / `PeriodLockedException` from the punch service | `{"status": false, "message": "<exception message>"}` |
| 500 | Transaction/unhandled error | `{"status": false, "message": "An error occured. Please try again later."}` |

**Special behavior / notes:** Same geofencing/branch logic and approved-request bypass as clock-in. Also stops the field-tracking session (`tracking_enabled: false` always on success) and sends `notifyClockOut`.

---

### GET /api/user/attendance/history
**Purpose:** Day-by-day attendance/leave/holiday/week-off calendar for the current user over a date range.
**Auth:** JWT + Device-Token. **Tenant scope:** current user, tenant-scoped holiday lookup. **Permission:** none.

**Query parameters:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `start_date` | string `Y-m-d` | No | Defaults to first day of the month 30 days ago. Invalid format silently falls back to default. |
| `end_date` | string `Y-m-d` | No | Defaults to `Y-m-28` of a month 30 days ahead. Invalid format falls back to default. Range is auto-swapped if `start_date > end_date`, and capped at 366 days. |

**Sample request:**
```bash
curl "https://hrms.shurttech.com/api/user/attendance/history?start_date=2026-09-01&end_date=2026-09-30" \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>"
```

**Success response — `200`:**
```json
{
  "status": true,
  "message": "Attendance data fetched successfully for current user",
  "data": [
    {
      "user_id": 101,
      "name": "Asha Rao",
      "email": "asha@example.com",
      "date": "2026-09-28",
      "day_name": "Monday",
      "is_future_date": 0,
      "task_count": 2,
      "clock_in": "2026-09-28 09:58:00",
      "clock_out": "2026-09-28 18:32:10",
      "total_hours": "8.53",
      "worked_hours": "8.53",
      "scheduled_shift_start": "09:30:00",
      "scheduled_shift_end": "18:30:00",
      "leave_type": null,
      "leave_reason": null,
      "leave_session": null,
      "holiday_name": null,
      "message": null,
      "week_off": null,
      "day_status": "Present"
    }
  ]
}
```
`day_status` values: `Present`, `Half Day`, `Absent`, `Checked In Only`, `Holiday`, `First Half Leave`, `Second Half Leave`, `Full Day Leave`, `Week Off`, `Upcoming`.

**Error responses:** `500 {"status": false, "message": "An error occured. Please try again later."}`.

**Special behavior / notes:** Built from a raw recursive-CTE SQL query (dates are validated against `^\d{4}-\d{2}-\d{2}$` before inlining — safe from injection; everything else is bound). Status priority: attendance record → holiday → leave → week-off → absent, with shift-based present/half-day/absent thresholds (< 20% of expected shift hours = Absent, 20–60% = Half Day, ≥ 60% = Present; falls back to a flat 2h/6h rule when no shift/worked-hours data exists).

> **Added 2026-12-09 (half-day plan Phase 4), additive keys:** every row also has `fixable` (bool) and `fix_reason` (string|null). `fixable: true` marks a past day that lost pay (half day / absent) that the employee can still fix; open `GET /api/user/attendance/day-fix-options?date=` for it. Locked payroll months are never fixable. No existing key changed.


---

### POST /api/user/attendance/track
**Purpose:** Single-ping GPS location update while clocked in (field tracking).
**Auth:** JWT + Device-Token. **Middleware:** `throttle:location-ingest` (40/min per user by default, configurable via `location.throttle_per_minute`). **Permission:** none.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `lat` | required (no type rule) | Yes | |
| `long` | required (no type rule) | Yes | |
| `address` | string | Yes | 5–255 chars |
| `battery_per` | any | No | |

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/user/attendance/track \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" -H "Content-Type: application/json" \
  -d '{"lat":28.6140,"long":77.2091,"address":"Near CP Metro","battery_per":75}'
```

**Success response — `200`:**
```json
{"status": true, "message": "Location saved successfully.", "tracking_enabled": true, "next_ping_seconds": 60}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Field tracking not enabled for user and `location.enforce_enabled` is on | `{"status": false, "message": "Location tracking is not enabled for your account.", "tracking_enabled": false, "next_ping_seconds": 0}` |
| 200 | No active clocked-in session | `{"status": false, "message": "User has not clocked in for any active shift.", "tracking_enabled": ..., "next_ping_seconds": 0}` |
| 200 | Already clocked out for the shift | `{"status": false, "message": "You have already checked out for this shift.", ...}` |
| 429 | Rate limit exceeded | `{"status": false, "message": "Too many location updates. Slow down.", "tracking_enabled": true, "next_ping_seconds": <config('location.default_ping_seconds', 60)>}` |
| 500 | Unhandled exception | `{"status": false, "message": "An error occured. Please try again later"}` |

**Special behavior / notes:** Internally routed through the same session-aware, idempotent batch-ingest path as `track-batch` (a synthetic 1-point batch with a server-generated `point_id`).

---

### POST /api/user/attendance/track-batch
**Purpose:** Buffered/batched GPS upload — app accumulates points locally and flushes periodically.
**Auth:** JWT + Device-Token. **Middleware:** `throttle:location-ingest`. **Permission:** none.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `points` | array | Yes | 1 to `config('location.batch_max', 60)` items. |
| `points[].point_id` | string | No | Max 64 chars — optional idempotency key. If omitted/empty, the server derives `sha1(lat\|long\|track_time)` (coords to 7 decimals, time as epoch second), so re-sending the same readings is deduplicated either way by a DB unique constraint. The app must keep each point's original `track_time` on retries. |
| `points[].lat` | numeric | Yes | |
| `points[].long` | numeric | Yes | |
| `points[].accuracy_meters` | numeric | No | 0–1000 |
| `points[].battery_per` | any | No | |
| `points[].address` | string | No | Max 255 |
| `points[].track_time` | required (any format) | Yes | |

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/user/attendance/track-batch \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" -H "Content-Type: application/json" \
  -d '{"points":[{"lat":28.61,"long":77.20,"track_time":"2026-09-28T10:00:00Z"},{"point_id":"uuid-2","lat":28.611,"long":77.201,"track_time":"2026-09-28T10:05:00Z"}]}'
```

**Success response — `200`:**
```json
{
  "status": true,
  "message": "Saved 2 of 2 points.",
  "data": {"saved": 2, "rejected": 0, "duplicates": 0, "session_id": 4821},
  "tracking_enabled": true,
  "next_ping_seconds": 60
}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Tracking not enabled + enforcement on | `{"status": false, "message": "Location tracking is not enabled for your account.", "tracking_enabled": false, "next_ping_seconds": 0}` |
| 200 | No active session to attach points to | `{"status": false, "message": "No active shift to attach location to.", ...}` |
| 429 | Rate limited | Same body as `/track`. |
| 500 | Unhandled | `{"status": false, "message": "An error occured. Please try again later"}` |

---

### GET /api/user/attendance/today
**Purpose:** Current user's today attendance snapshot + shift info, for the mobile home screen.
**Auth:** JWT + Device-Token. **Permission:** none. **Query params:** none.

**Success response — `200`:**
```json
{
  "status": true,
  "message": "Data fetch successfully!!!",
  "data": {
    "id": 4821,
    "date": "2026-09-28",
    "clock_in": "2026-09-28 09:58:00",
    "clock_out": "",
    "clock_in_lat": "28.6139",
    "clock_in_long": "77.2090",
    "clock_in_address": "Connaught Place, New Delhi",
    "clock_out_lat": "",
    "clock_out_long": "",
    "clock_out_address": "",
    "total_hours": "",
    "status": 0,
    "user_name": "Asha Rao",
    "profile_image": "https://hrms.shurttech.com/uploads/profiles/asha.jpg",
    "attendance_type": "manual_attendance",
    "user_email": "asha@example.com",
    "designation": "Software Engineer",
    "shift": "General Shift (09:30 AM - 06:30 PM)",
    "location_tracking": {"enabled": true, "ping_seconds": 60},
    "shifts": [
      {"user_shift_id": 812, "shift_id": 3, "name": "General Shift", "start_time": "09:30 AM", "end_time": "06:30 PM", "is_overnight": false, "is_additional": false, "status": "ongoing", "clock_in": "2026-09-28 09:58:00", "clock_out": null, "worked_minutes": 0},
      {"user_shift_id": 913, "shift_id": 7, "name": "Night Shift", "start_time": "10:00 PM", "end_time": "06:00 AM", "is_overnight": true, "is_additional": true, "status": "upcoming", "clock_in": null, "clock_out": null, "worked_minutes": 0}
    ],
    "can_mark_attendance": true,
    "attendance_block_reason": null
  }
}
```
(`attendance_type` is `manual_attendance | face_verification | biometric_only`. `can_mark_attendance` / `attendance_block_reason` — added 2026-10-04 — are `false` / the block message for a biometric-only employee: the app should hide Punch In/Out.)
(`shift` is `"Week Off"` on a weekoff day, or `"Shift not defined"` if no shift resolves — it always describes the day's main shift. `shifts` — added 2026-10-02 — lists every shift today, main first; `status` is `upcoming | ongoing | completed`. One item for a one-shift day.)

**Error responses:** `200 {"status": false, "message": "User not found"}`; `500 {"status": false, "message": "An error occured. Please try again later."}`.

**Special behavior / notes:** Night-shift aware — if there's no attendance row for today but yesterday's row has a null `clock_out`, that open session is returned instead.

---

### GET /api/user/attendance/today-locations
**Purpose:** GPS breadcrumb trail captured for the current user's attendance record today.
**Auth:** JWT + Device-Token. **Permission:** none.

**Success response — `200`:**
```json
{
  "status": true,
  "message": "Data fetch successfully!!!",
  "data": [
    {"track_time": "2026-09-28 10:00:00", "lat": "28.6100", "long": "77.2000", "address": "Near CP Metro"}
  ]
}
```

**Error responses:** `200 {"status": false, "message": "No attendance record found for today."}`; `500 {"status": false, "message": "Failed to load location history."}`.

---

### GET /api/user/attendance/punches
**Purpose:** Raw punch list + paired in/out sessions for one day (default today) — supports multi-session days.
**Auth:** JWT + Device-Token. **Permission:** none.

**Query parameters:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `date` | string `Y-m-d` | No | Defaults to today; invalid format silently falls back to today. |

**Success response — `200`:**
```json
{
  "status": true,
  "data": {
    "date": "2026-09-28",
    "punches": [
      {"id": 991, "direction": "in", "punched_at": "2026-09-28 09:58:00", "source": "mobile_app", "method": "gps", "lat": 28.6139, "long": 77.209, "address": "Connaught Place"}
    ],
    "sessions": [
      {"clock_in": "2026-09-28 09:58:00", "clock_out": "2026-09-28 18:32:10", "worked_hours": 8.57,
       "shift": {"user_shift_id": 812, "shift_id": 3, "name": "General Shift", "start_time": "09:30 AM", "end_time": "06:30 PM", "is_additional": false}}
    ],
    "open_session": null,
    "session_count": 1,
    "shifts": [ "...same items as GET /api/user/attendance/today → shifts..." ]
  }
}
```
(`sessions[].shift` and `shifts` added 2026-10-02.)

**Error responses:** `500 {"status": false, "message": "An error occured. Please try again later."}`.

---

### GET /api/user/attendance/current-session
**Purpose:** Cheap "am I clocked in right now" check for the mobile clock-in/out button state.
**Auth:** JWT + Device-Token. **Permission:** none.

**Success response — `200`:**
```json
{
  "status": true,
  "data": {
    "clocked_in": true,
    "session_number": 1,
    "clock_in_at": "2026-09-28 09:58:00",
    "open_since_seconds": 3600
  }
}
```
(`session_number`, `clock_in_at`, `open_since_seconds` are `null` when `clocked_in` is `false`.)

**Error responses:** `500 {"status": false, "message": "An error occured. Please try again later."}`.

---

### POST /api/user/attendance/regularization
**Purpose:** Submit a correction request for a past attendance day (missed punch, wrong time, WFH not marked, etc.).
**Auth:** JWT + Device-Token. **Permission:** none.
**Content-Type:** `multipart/form-data` if attaching a file, else `application/json`.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `date` | string `Y-m-d` | Yes | Must be today or earlier. |
| `request_type` | string | Yes | One of `in_time,out_time,both,full_day,wfh_not_marked,technical_issue`. |
| `in_time` | string `H:i` | Conditional | Required if `request_type` is `in_time` or `both`. Optional for `full_day` / `wfh_not_marked` / `technical_issue` (since 2026-12-02): send the real time if known; empty = the shift start time on approval. Ignored (not saved) for `out_time`. |
| `out_time` | string `H:i` | Conditional | Required if `request_type` is `out_time` or `both`. Optional for the 3 whole-day types (empty = the shift end time on approval). Ignored (not saved, `out_next_day` reset) for `in_time` — approval changes only the side the request type names. Must be after `in_time` — **except** for an overnight (night) shift, where an earlier out time means the next morning (e.g. in `22:00`, out `06:00`). |
| `out_next_day` | boolean | No | `1` = the out time is on the **day after** `date` (e.g. in `06:30`, out `09:00` the next morning = 26.5 h). With it, any out time is accepted. Default `0`. |
| `user_shift_id` | integer | No | Added 2026-10-02. Which of the day's shifts the request corrects — a `user_shift_id` from `GET /api/user/attendance/today` → `shifts`. Omit for the main shift. Must be one of the employee's shifts on `date`. |
| `reason` | string | Yes | Max 500 chars. |
| `file` | file | No | `jpg,jpeg,png,pdf,doc,docx`, max 2048 KB. |

**File uploads:** field `file`; stored on the `public` disk under `attendance_files/`.

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/user/attendance/regularization \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" \
  -F "date=2026-09-25" -F "request_type=in_time" -F "in_time=09:30" -F "reason=Forgot to clock in" -F "file=@proof.jpg"
```

**Success response — `200`:** `{"success": true, "message": "Request submitted successfully"}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Out time not after in time on a non-overnight shift | `{"success": false, "message": "Out time must be after in time"}` |
| 200 | `user_shift_id` is not one of the employee's shifts that day | `{"success": false, "message": "Choose one of your shifts on this date."}` |
| 200 | Duplicate request for same date + type (+ shift) | `{"success": false, "message": "Request already exists for this date."}` |
| 500 | Unhandled | `{"success": false, "message": "An error occurred. Please try again later."}` |

---

### GET /api/user/attendance/view-regularization
**Purpose:** List the current user's own regularization requests, paginated, with a status summary.
**Auth:** JWT + Device-Token. **Permission:** none.

**Query parameters (filters):**
| Field | Notes |
|---|---|
| `status` | `pending`/`approved`/`rejected`, or `all` (default: no filter). |
| `request_type` | one of the request-type enum values, or `all`. |
| `search` | matches `reason`, `date`, `request_type` (LIKE). |
| `start_date` / `end_date` | inclusive date range on `date`. |
| `per_page` | default 15. |

**Success response — `200`:**
```json
{
  "success": true,
  "message": "Regularization requests fetched successfully",
  "data": [
    {
      "id": 55, "date": "2026-09-25", "request_type": "in_time", "in_time": "09:30", "out_time": null, "out_next_day": false,
      "reason": "Forgot to clock in", "file": null, "status": "pending", "submit_date": "2026-09-25 20:11:03",
      "user_id": 101, "employee_id": "EMP-101", "user_name": "Asha Rao", "user_email": "asha@example.com",
      "profile_image": null, "designation": "Software Engineer", "approved_by": null, "approved_date": null,
      "shift_start_time": "10:00:00", "shift_end_time": "19:00:00",
      "original_in_time": "10:25:00", "original_out_time": "19:04:00", "original_out_next_day": false
    }
  ],
  "summary": {"total": 4, "pending": 1, "approved": 2, "rejected": 1},
  "links": {"first": "...", "last": "...", "prev": null, "next": null}
}
```

`out_next_day` (bool, added 2026-10-09): the requested out time is on the day after `date`. Until 2026-10-10 this endpoint (and the manager one) answered 500 — fixed.

**Added 2026-12-02 (new keys only — every existing key unchanged), on this endpoint and the manager one:** `shift_start_time` / `shift_end_time` (`H:i:s`, the shift of that day — the request's own shift for a multi-shift day; `null` if none), `original_in_time` / `original_out_time` (`H:i:s`, what was actually punched before the request — first in / last out; for an **approved** request, the punches it replaced; `null` = no punch), `original_out_next_day` (bool, the original out punch was on the day after `date`). Show these next to `in_time` / `out_time` so the employee and manager see "punched 10:25 → requested 10:00".

**Error responses:** `500 {"success": false, "message": "An error occurred. Please try again later."}`.

---

### GET /api/manager/attendance/view-regularization
**Purpose:** Regularization approval queue. A manager sees their direct reportees' requests; **since 2026-12-11 HR and admin see every employee's** (`App\Services\ApproverScope`, from `RbacService::scopeFor(user, 'attendance', 'approve')` = company). The caller's own requests are never listed.
**Auth:** JWT + Device-Token. **Permission/role required:** `RbacService::can($user, 'attendance', 'approve')` — checked in code (no route-level `permission:` middleware here, gate is inline).

**Query parameters (filters):** same as the employee endpoint (`status`, `request_type`, `search`, `start_date`, `end_date`) plus `user_id` to filter to one reportee. `per_page` default 15.

**Success response — `200`:** same shape as `view-regularization` plus a `reportees` array (`id`, `name`, `employee_id`, `designation`) listing everyone reporting to the caller — for HR / admin every active non-admin employee except the caller (the key keeps its name for the app).

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Caller lacks `attendance:approve` | `{"success": false, "message": "Unauthorized access. Only managers, admins or supervisors can approve requests."}` |
| 200 | No reportees | `{"success": true, "message": "No reportees found", "data": [], "summary": {...zeros...}, "links": {...nulls...}}` |
| 500 | Unhandled | `{"success": false, "message": "An error occurred. Please try again later."}` |

---

### POST /api/manager/attendance/update-regularization-approval
**Purpose:** Approve or reject a reportee's attendance regularization request.
**Auth:** JWT + Device-Token. **Permission/role required:** `attendance:approve`, and the record's owner must be covered by `scopeCoversOwner()` (admin/HR: any tenant record; manager: only direct reportees).

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `id` | integer | Yes | Must exist in `attendance_regularizations`. |
| `status` | string | Yes | `approved` or `rejected`. |
| `remarks` | string | No | Passed through to the approval workflow. |

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/manager/attendance/update-regularization-approval \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" -H "Content-Type: application/json" \
  -d '{"id":55,"status":"approved","remarks":"Confirmed with security logs"}'
```

**Success response — `200`:** `{"success": true, "message": "Attendance Regularizations status updated successfully."}` (or, under a multi-level approval chain: `"Recorded. Awaiting the next approval level."`)

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Caller lacks approve permission | `{"success": false, "message": "Unauthorized access. Only managers, admins can approve requests."}` |
| 200 | Record not found (tenant-scoped) | `{"success": false, "message": "Regularization request not found."}` |
| 200 | Caller not authorized for this specific owner (manager ≠ reporting head) | `{"success": false, "message": "You are not authorized to approve/reject this request. Only the reporting head can process it."}` |
| 200 | Already decided | `{"success": false, "message": "Cannot update a {status} Attendance Regularizations. Please contact admin if needed."}` |
| 200 | Approving a future-dated request | `{"success": false, "message": "Cannot create attendance for future date."}` |
| 200 | Multi-level approval workflow rejects the transition | `{"success": false, "message": "<RuntimeException message>"}` |
| 500 | Unhandled | `{"success": false, "message": "An error occurred. Please try again later."}` |

**Special behavior / notes:** First tries `ApprovalService::decide('regularization', ...)` (tenant's configurable multi-level workflow); if that returns `null` (tenant has no workflow configured), falls back to a legacy single-approver update. On approval, `AttendanceEntryService::applyRegularization()` writes/updates the actual attendance record.

---


## Fix this day, late waiver & short leave (added 2026-12-09)

New endpoints only (half-day plan Phases 4 & 6). JWT + Device-Token, `feature:attendance`. Envelope `{ "success", "message", "data" }`; a refused request is **422** with the reason in `message` (and `errors: [reason]`).

### GET /api/user/attendance/day-fix-options?date=Y-m-d
Why the day lost pay and what the employee can do. Each option opens an existing screen prefilled; nothing is saved here.
```json
{
  "success": true, "message": "Day fix options",
  "data": {
    "date": "2026-11-13", "fixable": true, "status": "half_day", "lost_days": 0.5,
    "reason": "Late #4, over the monthly limit of 3", "locked": false,
    "options": [
      {"type": "apply_leave", "label": "Apply a half-day leave",
       "prefill": {"start_date": "2026-11-13", "end_date": "2026-11-13", "leave_count": 0.5, "session": "first_half"},
       "leave_types": [{"id": 3, "name": "Casual Leave", "balance": 4}]},
      {"type": "comp_off", "label": "Use comp-off", "balance": 1, "prefill": {"start_date": "2026-11-13", "end_date": "2026-11-13", "leave_type_code": "comp_off"}},
      {"type": "regularization", "label": "Correct my punch times", "prefill": {"date": "2026-11-13"}},
      {"type": "late_waiver", "label": "Ask to excuse this late / early day", "prefill": {"date": "2026-11-13"}},
      {"type": "short_leave", "label": "Ask for short leave", "prefill": {"date": "2026-11-13", "side": "late", "minutes": 60}}
    ]
  }
}
```
`session`: `first_half` (came late), `second_half` (left early), `full_day` (absent). With `locked: true`, `options` is empty and `message` says to ask HR. Options appear only when allowed: the feature is on, a balance exists, the policy is on, and the cap is not reached.

### GET /api/user/attendance/day-requests?date=Y-m-d
My late-waiver / short-leave requests (newest 100; `?kind=late_waiver|short_leave` filters), plus the rules for the month of `date` (default today):
```json
{"rules": {"late_waiver": {"enabled": true, "monthly_cap": 2, "used_this_month": 1},
           "short_leave": {"enabled": true, "max_minutes": 120, "monthly_count": 2, "used_this_month": 0, "days_back": 7, "days_ahead": 30}},
 "requests": [{"id": 5, "date": "2026-11-02", "kind": "late_waiver", "kind_label": "Late waiver", "side": null, "minutes": null,
               "reason": "Bus late", "status": "approved", "decided_by": "HR name", "decided_at": "2026-12-09 17:25:57",
               "decision_remarks": null, "created_at": "2026-12-09 17:20:00"}]}
```

### POST /api/user/attendance/day-requests
| Field | Type | Required | Notes |
|---|---|---|---|
| `kind` | string | Yes | `late_waiver` or `short_leave` |
| `date` | `Y-m-d` | Yes | Late waiver: a past day that was late / early or cut. Short leave: 7 days back to 30 days ahead. |
| `side` | string | Short leave | `late` (arrive late) or `early` (leave early) |
| `minutes` | int | Short leave | 15 up to the company limit |
| `reason` | string | No | max 500 |

Refusals (422) include: `"Late waiver requests are not on for you"`, `"At most 2 late waiver(s) a month"`, `"This day was not late, early or cut — nothing to waive"`, `"Short leave is 15 to 120 minutes"`, `"This month is locked for payroll"`, `"This day is already settled"`.

### POST /api/user/attendance/day-requests/{id}/cancel
Withdraw your own pending request.

### GET /api/manager/attendance/day-requests
Requests of the employees the caller may approve (`attendance,approve` scope; never their own). `?status=` (default `pending`), `?kind=`, `?per_page=` (≤ 50). Rows as above plus `employee: {id, name, employee_id}`; `pagination` block.

### POST /api/manager/attendance/day-requests/{id}/decision
`action` = `approved` | `rejected`, `remarks` optional. With a "day_request" approval workflow, the message is "Recorded — waiting for the next approval level." until the last level. An approved waiver pays the day in full; an approved short leave stops those minutes counting as late / early.

### Push notifications (Phase 7)
When the company turns on reminders, pushes carry `data.type = "day_fix"` and `data.date` (when about one day). Open day-fix-options for that date. Request pushes carry `data.type = "day_request"` + `request_id` (+ `status` on decisions).

---

## Location Status

Controller: `app/Http/Controllers/Api/Attendance/LocationTrackingController.php`

### POST /api/location/status
**Purpose:** Report the device's location-permission/service status (on/off/denied/low-accuracy) — used to alert managers when an employee turns off location tracking mid-shift.
**Auth:** JWT + Device-Token. **Permission:** none.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `status` | string | Yes | One of `on,off,low_accuracy,denied`. |
| `latitude` | numeric | No | -90 to 90. |
| `longitude` | numeric | No | -180 to 180. |
| `accuracy` | numeric | No | ≥ 0. |
| `reason` | string | No | Max 255. |
| `battery_level` | integer | No | 0–100. |

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/location/status \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" -H "Content-Type: application/json" \
  -d '{"status":"off","reason":"user_disabled_gps","battery_level":54}'
```

**Success response — `200`:**
```json
{"success": true, "message": "Location status updated successfully", "data": {"status": "off", "timestamp": "2026-09-28 14:02:11"}}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 422 | Validation failure | `{"success": false, "errors": {"<field>": ["..."]}}` (this is the one endpoint in the module using the standard Laravel validation-error shape and a real 422, not 200) |
| 401 | No authenticated user resolved | `{"success": false, "message": "User not authenticated"}` |
| 500 | Unhandled | `{"success": false, "message": "Failed to update location status: <exception message>"}` |

**Special behavior / notes:** Only `status: "off"` triggers `LocationAlertService::sendLocationOffAlert()` (notifies managers); the alert-send is wrapped in its own try/catch so a notification failure never affects the 200 response. `on`/`low_accuracy`/`denied` are accepted and acknowledged but do not themselves send an alert.

---

## Travel / WFH Requests

Controller: `app/Http/Controllers/Api/Attendance/RequestController.php` (route prefix `request`)

### GET /api/request/type
**Purpose:** List active request types (e.g. Work From Home, Business Travel) for populating a picker.
**Auth:** JWT + Device-Token. **Permission:** none.

**Success response — `200`:**
```json
{"success": true, "message": "data fetched successfully.", "data": [{"id": 1, "type_name": "Work From Home", "description": "Remote work request"}]}
```
**Error responses:** `500 {"success": false, "message": "An error occured. Please try again later."}`.

---

### GET /api/request/view
**Purpose:** List the current user's own travel/WFH requests, paginated.
**Auth:** JWT + Device-Token. **Permission:** none. **Pagination:** fixed 15/page (not client-configurable here).

**Success response — `200`:**
```json
{
  "success": true, "message": "Data fetched successfully.",
  "data": {
    "requests": [
      {"id": 12, "request_type": "Work From Home", "request_type_id": 1, "start_date": "2026-10-01", "end_date": "2026-10-02", "reason": "Internet installation", "status": "PENDING", "comments": null, "applied_date": "2026-09-28"}
    ],
    "pagination": {"current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "next_page_url": null, "prev_page_url": null}
  }
}
```
**Error responses:** `500 {"success": false, "message": "An error occurred. Please try again later."}`.

---

### POST /api/request/store
**Purpose:** Submit a new travel/WFH request.
**Auth:** JWT + Device-Token. **Permission:** none. **Content-Type:** `multipart/form-data` if attaching a file.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `request_type_id` | integer | Yes | Must exist in `request_types`. |
| `start_date` | date | Yes | ≥ today. |
| `end_date` | date | Yes | ≥ `start_date`. |
| `reason` | string | Yes | Max 1000. |
| `attachment` | file | No | `jpg,jpeg,png,pdf,doc,docx`, max 5120 KB. |

**File uploads:** field `attachment`; stored on the public disk at `public/uploads/requests/attachments/` (client-supplied extension is used — not content-sniffed, unlike Expense's upload path).

**Sample request:**
```bash
curl -X POST https://hrms.shurttech.com/api/request/store \
  -H "Authorization: Bearer <jwt>" -H "Device-Token: <device-token>" \
  -F "request_type_id=1" -F "start_date=2026-10-01" -F "end_date=2026-10-02" -F "reason=Internet installation"
```

**Success response — `200`:** `{"success": true, "message": "Request created successfully."}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Overlapping pending/approved request for the date range | `{"success": false, "message": "You already have a pending or approved request for this date range."}` |
| 500 | Unhandled | `{"success": false, "message": "Failed to create request. Please try again."}` |

**Special behavior / notes:** A file-upload failure is caught and logged internally but does **not** fail the request — the request is created without the attachment. Writes a `RequestHistory` audit row (`CREATED`) and an `AuditLogger` entry; sends `notifyRequestSubmitted` (best-effort).

---

### POST /api/request/update/{id}
**Purpose:** Edit a still-pending travel/WFH request the caller owns.
**Auth:** JWT + Device-Token. **Permission:** none (ownership check only).

**Path parameters:** `id` — request ID.

**Request body:** same fields as `store` (all required again, i.e. a full replace, not a partial patch).

**Success response — `200`:** `{"success": true, "message": "Request updated successfully."}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Not the request's owner | `{"success": false, "message": "Unauthorized access."}` |
| 200 | Request not editable (not pending — `canBeEdited()`) | `{"success": false, "message": "Only pending requests can be updated."}` |
| 200 | Overlapping request for new date range (excluding self) | `{"success": false, "message": "You already have another pending or approved request for this date range."}` |
| 500 | Unhandled / `findOrFail` miss | `{"success": false, "message": "Failed to update request. Please try again."}` |

---

### POST /api/request/cancel/{id}
**Purpose:** Cancel (soft-cancel — sets status to `CANCELLED`, does not delete) a pending or approved request the caller owns.
**Auth:** JWT + Device-Token. **Permission:** none (ownership check only). **Body:** none.

**Success response — `200`:** `{"success": true, "message": "Request cancelled successfully."}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Not the owner | `{"success": false, "message": "Unauthorized access."}` |
| 200 | Not cancellable (`canBeCancelled()` false — e.g. already cancelled/rejected or in the past) | `{"success": false, "message": "This request cannot be cancelled."}` |
| 500 | Unhandled / not found | `{"success": false, "message": "Failed to cancel request. Please try again."}` |

**Special behavior / notes:** If the request was `APPROVED` before cancellation, `notifyRequestCancelled($existingRequest, wasApproved: true)` is sent, presumably to alert the approver that approved leave/travel time was pulled back.

---

### GET /api/manager/request/view
**Purpose:** List travel/WFH requests visible to the caller under RBAC scope (own team, or all-tenant for admin/HR). **Never lists the caller's own requests** (since 2026-12-11, `App\Services\ApproverScope`; HR / admin used to see theirs here).
**Auth:** JWT + Device-Token. **Permission/role required:** route middleware `permission:requests,view`, plus an inline `RbacService::scopeFor($user,'requests','view')` check that must resolve to a scope wider than `own` (`team` or tenant-wide).

**Query parameters (filters):**
| Field | Notes |
|---|---|
| `search` | matches requester name/email/employee_id. |
| `status` | exact match. |
| `request_type_id` | exact match. |
| `from_date` / `to_date` | both required together — range on `applied_date`. |

**Pagination:** fixed 15/page.

**Success response — `200`:**
```json
{
  "success": true, "message": "Requests fetched successfully.",
  "data": {
    "requests": [
      {"id": 12, "request_type_id": 1, "request_type": "Work From Home", "name": "Asha Rao", "employee_id": "EMP-101", "email": "asha@example.com", "start_date": "2026-10-01", "end_date": "2026-10-02", "duration_days": 2, "reason": "Internet installation", "status": "PENDING", "comments": null, "applied_date": "2026-09-28"}
    ],
    "pagination": {"current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "next_page_url": null, "prev_page_url": null}
  }
}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 403 | `EnsurePermission` blocks (`requests:view` missing) | JSON abort — `{"message": "You do not have permission for this action."}` (standard `abort(403, ...)` shape) |
| 403 | Inline scope check fails (scope is `null` or `own`) | `{"success": false, "message": "You do not have permission to view these requests."}` |
| 200 | Team scope, but no reportees | `{"success": true, "message": "No team members found.", "data": {"requests": [], "pagination": {...zeros...}}}` |
| 500 | Unhandled | `{"success": false, "message": "An error occurred. Please try again later."}` |

---

### POST /api/manager/request/update-status
**Purpose:** Approve or reject a travel/WFH request.
**Auth:** JWT + Device-Token. **Permission/role required:** route middleware `permission:requests,approve`, plus `scopeCoversOwner()` per-record check (manager limited to own reportees; admin/HR tenant-wide).

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `id` | integer | Yes | Must exist in `requests`. |
| `status` | string | Yes | `APPROVED` or `REJECTED`. |
| `comments` | string | Conditional | Required if `status = REJECTED`, else optional, max 500. |
| `remarks` | string | No | Max 250; takes precedence over `comments` for the stored value if both are given. |

**Success response — `200`:** `{"success": true, "message": "Request APPROVED successfully."}` (or `REJECTED`).

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 403 | `EnsurePermission` blocks | abort(403) JSON shape |
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Caller not authorized for this owner | `{"success": false, "message": "You do not have permission to view these requests."}` |
| 200 | Request not pending | `{"success": false, "message": "Only pending requests can be approved or reject."}` |
| 200 | Missing required rejection comment | `{"success": false, "message": "<first validator error>"}` |
| 500 | Unhandled | `{"success": false, "message": "An error occured. Please try again later."}` |

---

### GET /api/request/detail/{id}
**Purpose:** Full detail view of one request — employee profile, request fields, attachments, and full status-change history.
**Auth:** JWT + Device-Token. **Permission/role required:** `scopeCoversOwner($user,'requests','view', ownerId)` inline (own request, or manager/admin scope covering the owner).

**Success response — `200`:**
```json
{
  "success": true,
  "message": "Request details fetched successfully.",
  "data": {
    "employee": {"id": 101, "name": "Asha Rao", "email": "asha@example.com", "employee_id": "EMP-101", "contact": "+91...", "profile_image": null},
    "request_details": {"id": 12, "request_type_id": 1, "request_type": "Work From Home", "start_date": "2026-10-01", "end_date": "2026-10-02", "duration_days": 2, "reason": "Internet installation", "status": "PENDING", "comments": null, "applied_date": "2026-09-28", "created_at": "2026-09-28 20:00:00", "updated_at": "2026-09-28 20:00:00"},
    "attachments": [{"file_url": "https://hrms.shurttech.com/uploads/requests/attachments/xyz.pdf", "file_type": "application/pdf"}],
    "history": [{"id": 1, "action": "CREATED", "comments": null, "action_by": {"id": 101, "name": "Asha Rao", "employee_id": "EMP-101"}, "old_values": null, "new_values": {"...":"..."}, "created_at": "2026-09-28 20:00:00"}]
  }
}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Not found | `{"success": false, "message": "Request not found."}` |
| 200 | Not authorized | `{"success": false, "message": "You do not have permission to view this request."}` |
| 500 | Unhandled (message includes raw exception text — a bug: leaks `$e->getMessage()` into the client response) | `{"success": false, "message": "An error occurred while fetching request details. Please try again later.<exception message>"}` |

---

## Overtime

> **Per-employee overtime rules (2026-10-02).** Admin/HR can give one employee custom overtime rules (Employee 360 → Policies). On `POST /api/overtime/requests/store` and `POST /api/overtime/requests/update/{id}` the employee's own daily cap / approval / auto-approve values replace the company's, and two extra refusals are possible (HTTP 200, `success: false`): `"This employee is not eligible for overtime."` and `"Overtime cannot exceed {cap} hours in a month for this employee ({booked} already booked)."`. Response shapes are unchanged.

> **Company Policies → Overtime (2026-10-06).**
> - **List responses.** `GET /api/overtime/requests` and `GET /api/overtime/pending-approvals` add `data.overtime_enabled` (bool) and `data.overtime_mode` (`request` | `auto`). Each request item adds `source` (`request` | `auto`; `auto` = calculated from attendance and already approved).
> - **When to show "Request overtime".** Only when `overtime_enabled && overtime_mode == "request"`.
> - **New refusals.** `POST /api/overtime/requests/store`, `update/{id}` and `approve/{id}` can also refuse (HTTP 200, `success: false`) with:
>   - `"Overtime is turned off for your company."`
>   - `"Overtime is calculated automatically from your attendance — no request is needed."` (employee requests in auto mode)
>   - `"Overtime must be at least N hours per day."`
>   - `"Overtime hours cannot exceed N hours per day."`
>   - `"Overtime cannot exceed N hours in a month (M hours already booked)."` The company monthly cap is now enforced, not only the per-employee one.
> - **Rejected dates.** A date whose request was rejected can be requested again; the old row is reopened as pending.
> - **Approve.** `approve/{id}` with hours above the per-day maximum now returns a JSON message (it used to return a bare `200` body).

> **Request limits (2026-10-03).** `POST /api/user/attendance/regularization` and `POST /api/request/store` (+ request update) can also refuse with HTTP 200, `success: false` when a company or per-employee limit is hit: `"Regularization can only be requested for the last N day(s)."`, `"At most N regularization request(s) can be raised for {Month YYYY} — that many are already pending or approved."`, `"Work from home must be requested at least N day(s) in advance."`, `"Work from home is limited to N day(s) a month — this would make M day(s) in {Month YYYY}."`. Travel requests are not limited. Response shapes are unchanged.

Controller: `app/Http/Controllers/Api/Attendance/OvertimeController.php` (route prefix `overtime`)

### GET /api/overtime/requests
**Purpose:** List the current user's own overtime requests, paginated.
**Auth:** JWT + Device-Token. **Permission:** none.

**Query parameters (filters):** `status`, `from_date`/`to_date` (range on `date`). **Pagination:** fixed 15/page.

**Success response — `200`:**
```json
{
  "success": true, "message": "Overtime requests retrieved successfully",
  "data": {
    "requests": [
      {"id": 9, "date": "2026-09-20", "date_formatted": "20 Sep 2026", "overtime_hours": "2.5", "approved_hours": null, "reason": "Month-end close", "status": "pending", "status_label": "Pending", "rejection_reason": null, "created_at": "2026-09-20T18:05:00.000000Z", "created_at_formatted": "20 Sep 2026 06:05 PM"}
    ],
    "pagination": {"current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null}
  }
}
```

**Error responses:** `500 {"success": false, "message": "An error occured.Please try again later."}`.

---

### GET /api/overtime/requests/detail/{id}
**Purpose:** Full detail of a single overtime request (own or, if authorized, a reportee's).
**Auth:** JWT + Device-Token. **Permission/role required:** `scopeCoversOwner($user,'overtime','view', ownerId)`.

**Success response — `200`:**
```json
{
  "success": true, "message": "Overtime request retrieved successfully",
  "data": {
    "id": 9, "user_id": 101, "user_name": "Asha Rao", "user_email": "asha@example.com", "employee_id": "EMP-101",
    "department": 3, "designation": 7, "date": "2026-09-20", "date_formatted": "20 Sep 2026",
    "overtime_hours": "2.5", "approved_hours": null, "reason": "Month-end close", "status": "pending",
    "status_label": "Pending", "rejection_reason": null, "approver_name": null,
    "created_at": "2026-09-20T18:05:00.000000Z", "created_at_formatted": "20 Sep 2026 06:05 PM",
    "approved_at": null, "approved_at_formatted": null
  }
}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Not found (tenant-scoped) | `{"success": false, "message": "Request not found"}` |
| 200 | Not authorized | `{"success": false, "message": "Unauthorized access to this request"}` |
| 500 | Unhandled | `{"success": false, "message": "An error occured.Please try again later."}` |

---

### POST /api/overtime/requests/store
**Purpose:** Submit an overtime request for a date.
**Auth:** JWT + Device-Token. **Permission:** none.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `date` | date | Yes | |
| `overtime_hours` | numeric | Yes | 0.5–24. |
| `reason` | string | Yes | 3–500 chars. |

**Success response — `200`:** `{"success": true, "message": "Overtime request submitted successfully"}` (or `"Overtime request auto-approved successfully"` if tenant settings auto-approve).

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Duplicate request for the date | `{"success": false, "message": "You have already submitted an overtime request for this date"}` |
| 200 | Exceeds tenant's `max_hours_per_day` setting | `{"success": false, "message": "Overtime hours cannot exceed {N} hours per day"}` |
| 500 | Unhandled — **note: response body says `"success": true` on the 500 path (bug in the controller)** | `{"success": true, "message": "An error occured.Please try again later."}` |

**Special behavior / notes:** Status is auto-set to `approved` if the tenant's `OvertimeSetting` has `require_approval = false`, or if `overtime_hours <= auto_approve_limit`; otherwise `pending`. Settings are looked up per-tenant, falling back to a global (`tenant_id IS NULL`) default row.

---

### POST /api/overtime/requests/update/{id}
**Purpose:** Edit a still-pending overtime request the caller owns.
**Auth:** JWT + Device-Token. **Permission:** none (ownership + pending-status check).

**Request body:** same as `store`.

**Success response — `200`:** `{"success": true, "message": "Overtime request updated successfully"}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Not found (own + tenant scoped) | `{"success": false, "message": "Overtime request not found"}` |
| 200 | Not pending | `{"success": false, "message": "Only pending requests can be updated"}` |
| 200 | Another request already exists for the new date | `{"success": false, "message": "You already have an overtime request for this date"}` |
| 200 | Exceeds `max_hours_per_day` | `{"success": false, "message": "Overtime hours cannot exceed {N} hours per day"}` |
| 500 | Unhandled (`success: true` bug, same as store) | `{"success": true, "message": "An error occured.Please try again later."}` |

---

### GET /api/overtime/requests/delete/{id}
**Purpose:** Cancel (hard-delete) a still-pending overtime request the caller owns. **Note:** registered as `GET`, not `DELETE` — mutates state on a GET request.
**Auth:** JWT + Device-Token. **Permission:** none (ownership + pending-status check).

**Success response — `200`:** `{"success": true, "message": "Overtime request cancelled successfully"}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Not found | `{"success": false, "message": "Overtime request not found"}` |
| 200 | Not pending | `{"success": false, "message": "Only pending requests can be cancelled"}` |
| 500 | Unhandled (`success: true` bug) | `{"success": true, "message": "An error occured.Please try again later."}` |

---

### GET /api/overtime/pending-approvals
**Purpose:** Overtime approval list. A manager sees **their reportees'** requests — employees for whom the caller is a reporting head (any head, `user_reporting_heads`); **since 2026-12-11 HR and admin see every employee's** (`App\Services\ApproverScope`, scope of `overtime:approve`). The caller's own requests are never listed. **Since 2026-12-03** it lists every status (pending, approved, rejected), pending first, then newest date; before that it showed only pending requests of the whole company. Built by `App\Services\Attendance\OvertimeTeamListService`. URL and message kept for the production app.
**Auth:** JWT + Device-Token. **Permission/role required:** `RbacService::can($user, 'overtime', 'approve')` inline (admin, HR, manager; since 2026-12-11 — was a plain `role` check for admin/manager only, which locked HR out). An employee gets `403`.

**Query parameters (filters):** `status` (`pending` / `approved` / `rejected`; anything else or left out = all, added 2026-12-03), `from_date`, `to_date`, `user_id`. **Pagination:** `per_page` (default 20).

**Item keys:** every older key is unchanged. Added 2026-12-03: `status_label`, `source` (`request` | `auto`), `approved_hours` (string, 1 decimal, or null), `rejection_reason`, `decided_by` (approver/rejecter name), `decided_at` + `decided_at_formatted` (all three null while pending).

**Success response — `200`:**
```json
{
  "success": true, "message": "Pending approvals retrieved successfully",
  "data": {
    "requests": [
      {"id": 9, "user": {"id": 101, "name": "Asha Rao", "email": "asha@example.com", "employee_id": "EMP-101"}, "date": "2026-09-20", "date_formatted": "20 Sep 2026", "overtime_hours": "2.5", "reason": "Month-end close", "status": "pending", "created_at": "...", "created_at_formatted": "20 Sep 2026 06:05 PM", "status_label": "Pending", "source": "request", "approved_hours": null, "rejection_reason": null, "decided_by": null, "decided_at": null, "decided_at_formatted": null}
    ],
    "pagination": {"current_page": 1, "per_page": 20, "total": 1, "last_page": 1, "next_page_url": null, "prev_page_url": null}
  }
}
```

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 403 | Not admin/manager | `{"success": false, "message": "Unauthorized access. Only admin and managers can view pending approvals."}` |
| 500 | Unhandled | `{"success": false, "message": "Failed to retrieve pending approvals: <exception message>"}` (leaks exception text) |

---

### POST /api/overtime/approve/{id}
**Purpose:** Approve a pending overtime request, optionally overriding the approved hour count.
**Auth:** JWT + Device-Token. **Permission/role required:** `RbacService::can($user, 'overtime', 'approve')` (admin, HR, manager — same check as pending-approvals), then the request must be in scope: HR / admin any employee, a manager only their team, never your own (`SelfApproval`, admin excepted) → `403`.

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `approved_hours` | numeric | No | 0–24; defaults to the requested `overtime_hours` if omitted. |
| `comments` | string | No | Max 500. |

**Success response — `200`:** `{"success": true, "message": "Overtime request approved successfully"}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 403 | Not admin/manager | `{"success": false, "message": "Unauthorized to approve requests"}` |
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Not found (tenant-scoped) | `{"success": false, "message": "Request not found"}` |
| 200 | Already decided | `{"success": false, "message": "Request is already {status}"}` |
| **200 (malformed)** | `approved_hours` exceeds tenant's `max_hours_per_day` | Bare `response()->json(200)` — **this sends the integer `200` as the JSON body with HTTP status `200`, not an error object; a known bug, document as-is.** |
| 500 | Unhandled | `{"success": false, "message": "An error occured.Please try again later."}` |

---

### POST /api/overtime/reject/{id}
**Purpose:** Reject a pending overtime request.
**Auth:** JWT + Device-Token. **Permission/role required:** same as approve (since 2026-12-11 — before, reject had no owner check, so any manager could reject any employee's request). Out of scope or your own → `403` `{"success": false, "message": "You are not authorized to reject this request."}` (or the self-approval message).

**Request body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `rejection_reason` | string | No | Optional since 2026-12-03 (was required, 3–500 chars). Up to 500 chars; empty or left out → saved as NULL and the employee's notification has no "Reason:" part. |

**Success response — `200`:** `{"success": true, "message": "Overtime request rejected"}`

**Error responses:**
| Status | Condition | Body |
|---|---|---|
| 200 | Not admin/manager (note: 200 here, unlike `approve`'s 403) | `{"success": false, "message": "Unauthorized to reject requests"}` |
| 200 | Validation failure | `{"success": false, "message": "<first validator error>"}` |
| 200 | Not found | `{"success": false, "message": "Request not found"}` |
| 200 | Already decided | `{"success": false, "message": "Request is already {status}"}` |
| 500 | Unhandled | `{"success": false, "message": "An error occured.Please try again later."}` |

---

## Sites & Site Visits (added 2026-11-02)

**Shown as "Outlets" / "Outlet Visits" (2026-11-24):** the web screens and API messages say *Outlet*; every URL, JSON key (`site`, `site_id`, `site_code`, `site_name`) and the `SITE-0001` code format are unchanged.

Controller: `app/Http/Controllers/Api/Site/SiteVisitController.php` (rules in `App\Services\Site\SiteVisitService` — the same ones the web "My Site Visits" page uses).
**Auth:** JWT + Device-Token. **Feature:** `site_management` must be on for the company (otherwise the `feature` middleware refuses). **Permissions:** `site_visits` module — employees: own visits; managers: own visits, view their team's; HR/admin: whole company.
**Envelope:** `{"success": true, "message": "...", "data": {...}}`. A refused request is `422 {"success": false, "message": "<reason>", "errors": ["<reason>"]}`; a validation failure is `422 {"success": false, "message": "<first error>", "errors": {field: [...]}}`.

**Visit object** (used by every endpoint below):
```json
{
  "id": 41, "visit_date": "2026-11-02", "visited_at": "2026-11-02 11:42:10",
  "site": {"id": 7, "site_code": "SITE-0007", "site_name": "Sector 62 Office", "district": "Gautam Buddha Nagar", "address": "A-12, Sector 62, Noida"},
  "contact_person_name": "Ramesh", "contact_mobile": "9876543210", "remarks": "Checked the new installation.",
  "current_stock": 120, "date_of_stock_received": "2026-11-20",
  "file_url": "https://…/upload_new/site_visits/7/2026/11/<uuid>.jpg", "file_name": "<uuid>.jpg",
  "latitude": "28.6270000", "longitude": "77.3727000", "edited_at": null, "can_edit": true
}
```
`can_edit` is true only for the caller's own visit on the day it was recorded.

**Which endpoints each screen uses (added 2026-11-03):**
| Screen | Employee | Manager |
|---|---|---|
| Open the module | `GET /api/site-visits/meta` → hide Team / Record buttons per `can_see_team` / `can_record` | same (`can_see_team: true`) |
| My Visits list + cards | `GET /api/site-visits` (+ `filter-options`) | same |
| Record visit | `GET /api/sites` → `POST /api/site-visits` | same |
| Edit visit (today) | `POST /api/site-visits/{id}` when `can_edit` | same |
| Visit detail | `GET /api/site-visits/{id}` | same, also for a team member's visit |
| Team Visits list + cards | — (403) | `GET /api/manager/site-visits` (+ `filter-options?tab=team`) |
| Team reports | — | `GET /api/manager/site-visits/day-wise`, `/monthly`, `/monthly/{userId}` |

### GET /api/site-visits/meta
**Purpose:** What the caller can do here, so the app shows the right tabs and buttons, plus the form rules. **Permission:** `site_visits,view`.
**Success — 200:** `data: {"today": "2026-11-03", "role": "manager", "can_record": true, "can_edit": true, "can_see_team": true, "view_scope": "team", "rules": {"visit_date": "always today (not sent by the app)", "edit": "own visit, on the same day only", "remarks_max": 2000, "contact_person_name_max": 191, "contact_mobile_digits": 10, "current_stock": "optional, number >= 0", "date_of_stock_received": "optional, Y-m-d, not in the future", "file_max_kb": 10240, "file_types": ["jpg", "jpeg", "png", "webp", "pdf", "doc", "docx", "xls", "xlsx"]}}`
`can_see_team` is true for a team (manager) or company (HR/admin) `site_visits:view` scope — show the Team Visits tab only then. `view_scope` is `own` / `team` / `company`.

### GET /api/site-visits/filter-options
**Purpose:** Dropdown data for the list filters. **Permission:** `site_visits,view`.
**Query:** `tab=team` for the Team Visits filters (ignored — falls back to My Visits — when `can_see_team` is false).
**Success — 200:** My Visits: `data: {"tab": "mine", "sites": [{"id": 7, "label": "SITE-0007 · Sector 62 Office"}]}` (only sites the caller has visited). Team: `data: {"tab": "team", "sites": [...], "employees": [{"id", "name", "employee_id"}]}` (sites the team visited; active team members, the caller excluded).

### GET /api/sites
**Purpose:** Active sites to pick from when recording a visit. **Permission:** `site_visits,create`.
**Query:** `search` (code / name / district), `page`, `per_page` (default 50, max 100).
**Success — 200:** `data: {"sites": [{"id", "site_code", "site_name", "state", "district", "address", "location", "latitude", "longitude"}], "pagination": {"total", "current_page", "last_page", "per_page"}}`

### GET /api/site-visits
**Purpose:** My visits, newest first, with summary counts. **Permission:** `site_visits,view`.
**Query:** `date` (YYYY-MM-DD) **or** `month` (YYYY-MM) **or** `date_from` / `date_to` (YYYY-MM-DD, either or both), `search` (site name/code, contact name, mobile, remarks), `site_id`, `page`, `per_page` (default 20, max 50). Malformed filter values are ignored. No date filter = all my visits (the web page defaults to this month — send `date_from` = 1st of the month, `date_to` = today to match it).
**Success — 200:** `data: {"today": "2026-11-03", "filters": {<the filters applied>}, "summary": {"visits": 12, "sites": 5, "days": 8, "today": 2}, "visits": [<visit>], "pagination": {...}}` — `summary` follows the filters except `today` (always today's count); `sites` = different sites, `days` = days with at least one visit. `filters` and `summary` were added 2026-11-03; older fields are unchanged.

### GET /api/manager/site-visits
**Purpose:** **Team Visits** — visits by everyone in my `site_visits:view` scope **except me** (manager: direct reportees; HR/admin: whole company), newest first. Read-only (`can_edit` is false on these). **Permission:** `site_visits,view` with a team or company scope.
**Query:** `search`, `user_id`, `site_id`, `date_from` / `date_to`, `date`, `month`, `page`, `per_page` (default 20, max 50). **No date filter = this month so far.** A `user_id` outside my team simply returns nothing.
**Success — 200:** `data: {"today", "filters": {...}, "summary": {"visits", "employees", "sites", "today"}, "visits": [<visit> + {"employee": {"id", "name", "employee_id"}}], "pagination": {...}}` — `employees` = team members with at least one visit in the period.
**403:** `{"success": false, "message": "You do not have a team to view."}` (employee scope `own`).

### GET /api/site-visits/{id}
**Purpose:** One visit — my own, or one in my view scope (manager: team; HR/admin: company). **Permission:** `site_visits,view`.
**Success — 200:** `data: <visit>`. **403:** `{"success": false, "message": "You cannot view this visit."}`. **404:** `{"success": false, "message": "Visit not found."}` when the id is not in the company (also on `POST /api/site-visits/{id}`).

### POST /api/site-visits
**Purpose:** Record a visit. The visit date is **always today** (server clock) — any date sent is ignored. **Permission:** `site_visits,create`.
**Body (multipart/form-data when a file is sent, otherwise JSON is fine):**
| Field | Type | Required | Notes |
|---|---|---|---|
| `site_id` | integer | Yes | An **active** site of the company (from `GET /api/sites`). |
| `remarks` | string | Yes | Up to 2000 characters. |
| `contact_person_name` | string | No | Up to 191 characters. |
| `contact_mobile` | string | No | Exactly 10 digits. |
| `current_stock` | number | No | Stock found at the outlet, ≥ 0 (decimals allowed). Returned as a number, or `null` when not filled. |
| `date_of_stock_received` | date `Y-m-d` | No | When that stock was received; today or earlier. |
| `file` | file | No | jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx — up to 10 MB. |
| `latitude` / `longitude` | numeric | No | Phone location; send both or neither. |

**Success — 200:** `{"success": true, "message": "Visit recorded.", "data": <visit>}`. **422:** `"Choose an active outlet."`, validation errors, or a file type/size problem.

### POST /api/site-visits/{id} (also PUT)
**Purpose:** Edit my own visit **on the same day only**. Site and date can't be changed. Use POST (multipart) to send a new file — PHP doesn't read multipart bodies on PUT. **Permission:** `site_visits,edit`.
**Body:** `remarks` (required), `contact_person_name`, `contact_mobile`, `current_stock`, `date_of_stock_received` (a field left out keeps its value; sent empty clears it), `file` (replaces the current one), `remove_file` (1 = delete the current file).
**Success — 200:** `{"success": true, "message": "Visit updated.", "data": <visit>}`. **422:** `"You can only edit your own visits."` or `"A visit can only be edited on the day it was recorded."`.

### GET /api/manager/site-visits/day-wise
**Purpose:** Every visit on one day by the people in my `site_visits:view` scope (manager: self + reportees; HR/admin: company; employee: self). **Permission:** `site_visits,view`.
**Query:** `date` (YYYY-MM-DD, default today, never in the future), `user_id`, `site_id`, `page`, `per_page` (default 25, max 50).
**Success — 200:** `data: {"date": "2026-11-02", "visits": [<visit> + {"employee": {"id", "name", "employee_id"}}], "pagination": {...}}`

### GET /api/manager/site-visits/monthly
**Purpose:** One row per employee (in scope) with visits in the month, busiest first. **Permission:** `site_visits,view`.
**Query:** `month` (YYYY-MM, default this month), `user_id`.
**Success — 200:** `data: {"month": "2026-11", "employees": [{"user_id", "name", "employee_id", "visits", "sites", "days", "last_visit"}]}` — `sites` = different sites visited, `days` = days with at least one visit.

### GET /api/manager/site-visits/monthly/{userId}
**Purpose:** One employee's month, day by day (up to today). **Permission:** `site_visits,view` and the employee must be in my scope.
**Query:** `month` (YYYY-MM, default this month).
**Success — 200:** `data: {"employee": {"id", "name", "employee_id"}, "month", "totals": {"visits", "sites", "days"}, "days": [{"date", "visits", "sites": ["<site name>", …]}], "visits": [<visit>]}`
**403:** `{"success": false, "message": "You cannot see this employee's visits."}`
