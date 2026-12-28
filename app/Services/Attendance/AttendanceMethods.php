<?php

namespace App\Services\Attendance;

use App\Services\FeatureService;

/**
 * user_job_details.attendance_type: how an employee marks attendance, and which
 * plan feature each way needs. biometric_only = punches come only from the
 * terminal; the mobile app's clock-in/out is blocked (Api\Attendance\AttendanceController).
 */
class AttendanceMethods
{
    /** method => feature key */
    public const FEATURES = [
        'manual_attendance' => 'attendance',
        'face_verification' => 'attendance_face',
        'biometric_only' => 'attendance_biometric',
    ];

    public const LABELS = [
        'manual_attendance' => 'Manual',
        'face_verification' => 'Face Verification',
        'biometric_only' => 'Biometric Only',
    ];

    public function __construct(private FeatureService $features)
    {
    }

    public function inPlan(string $method): bool
    {
        return isset(self::FEATURES[$method]) && $this->features->enabledForCurrentTenant(self::FEATURES[$method]);
    }
}
