<?php

namespace App\Services\Attendance;

use App\Models\AttendanceLocation;

/** Result of AttendanceLocationGuard::check(). */
final class LocationCheck
{
    /**
     * @param  AttendanceLocation|null  $location  the location the punch belongs to (null = none applies)
     * @param  float|null  $distance  metres from it; null when no distance was checked
     * @param  string|null  $reason  attendance_logs failure reason; null = allowed
     * @param  array<string, mixed>  $details  extra data for that log row
     */
    private function __construct(
        public readonly ?AttendanceLocation $location = null,
        public readonly ?float $distance = null,
        public readonly ?string $reason = null,
        public readonly string $message = '',
        public readonly array $details = [],
    ) {}

    public static function allow(?AttendanceLocation $location = null, ?float $distance = null): self
    {
        return new self($location, $distance);
    }

    /** @param  array<string, mixed>  $details */
    public static function refuse(string $reason, string $message, array $details = []): self
    {
        return new self(null, null, $reason, $message, $details);
    }

    public function refused(): bool
    {
        return $this->reason !== null;
    }
}
