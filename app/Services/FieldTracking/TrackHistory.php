<?php

namespace App\Services\FieldTracking;

use App\Models\AttendanceTrackingDaily;
use App\Models\AttendanceTrackingPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The GPS points of an attendance day for maps and lists, whatever is left of them: all raw points while they are in
 * the database, else the short route saved in attendance_tracking_daily (TrackingDaySummary). Callers get the same
 * AttendanceTrackingPoint objects either way; points of a saved route have no address and no battery level.
 *
 * For today's points use AttendanceTrackingPoint directly.
 */
class TrackHistory
{
    /** @var array<int, ?AttendanceTrackingDaily> attendance id => its saved day, null = raw points are complete */
    private array $archived = [];

    /** @return Collection<int, AttendanceTrackingPoint> with $date only the points of that calendar day */
    public function forAttendance(int $attendanceId, ?string $date = null): Collection
    {
        $day = $this->archivedDay($attendanceId);

        return $day ? $this->points($day, $attendanceId, $date) : AttendanceTrackingPoint::forAttendanceId($attendanceId, $date)->get()->toBase();
    }

    /**
     * @param  list<int>  $attendanceIds
     * @return Collection<int|string, Collection<int, AttendanceTrackingPoint>> attendance id => points
     */
    public function forAttendances(array $attendanceIds): Collection
    {
        $this->load($attendanceIds);
        $archived = array_filter(array_intersect_key($this->archived, array_flip($attendanceIds)));
        /** @var array<int|string, Collection<int, AttendanceTrackingPoint>> $tracks */
        $tracks = AttendanceTrackingPoint::forAttendanceIds(array_values(array_diff($attendanceIds, array_keys($archived))))->toBase()->groupBy('attendance_id')->all();
        foreach ($archived as $attendanceId => $day) {
            $tracks[$attendanceId] = $this->points($day, $attendanceId);
        }

        return collect($tracks);
    }

    /** The saved day when raw points of it are missing (archived), else null. */
    public function archivedDay(int $attendanceId): ?AttendanceTrackingDaily
    {
        $this->load([$attendanceId]);

        return $this->archived[$attendanceId];
    }

    /** @param list<int> $attendanceIds */
    private function load(array $attendanceIds): void
    {
        $new = array_values(array_diff($attendanceIds, array_keys($this->archived)));
        $this->archived += array_fill_keys($new, null);
        if ($new === [] || ! TravelDistanceService::hasDailyTable()) {
            return;
        }

        $days = AttendanceTrackingDaily::query()
            ->join('attendances as a', fn ($join) => $join->on('a.user_id', '=', 'attendance_tracking_daily.user_id')->on('a.date', '=', 'attendance_tracking_daily.date'))
            ->whereIn('a.id', $new)
            ->get(['attendance_tracking_daily.*', 'a.id as for_attendance_id']);
        if ($days->isEmpty()) {
            return;
        }
        $dates = $days->map(fn (AttendanceTrackingDaily $day) => $day->date->toDateString())->unique()->values();
        $raw = DB::table('attendance_tracking_sessions as s')->join(AttendanceTrackingPoint::table().' as p', 'p.session_id', '=', 's.id')
            ->whereIn('s.tenant_id', $days->pluck('tenant_id')->unique())->whereColumn('p.tenant_id', 's.tenant_id')
            ->whereIn('s.user_id', $days->pluck('user_id')->unique())->whereIn('s.date', $dates)
            ->groupBy('s.user_id', 's.date')->selectRaw("CONCAT(s.user_id, '|', s.date) as person_day, COUNT(*) as points")->pluck('points', 'person_day');

        foreach ($days as $day) {
            if ((int) ($raw[$day->user_id.'|'.$day->date->toDateString()] ?? 0) < (int) $day->point_count) {
                $this->archived[(int) $day->getAttribute('for_attendance_id')] = $day;
            }
        }
    }

    /** @return Collection<int, AttendanceTrackingPoint> */
    private function points(AttendanceTrackingDaily $day, int $attendanceId, ?string $date = null): Collection
    {
        $midnight = Carbon::parse($day->date->toDateString());
        $points = [];
        foreach ($day->route ?? [] as $trail) {
            foreach ($trail['p'] as [$seconds, $lat, $long]) {
                $time = $midnight->copy()->addSeconds((int) $seconds);
                if ($date === null || $time->toDateString() === $date) {
                    $points[] = (new AttendanceTrackingPoint)->forceFill(['id' => count($points) + 1, 'track_time' => $time->format('Y-m-d H:i:s'),
                        'lat' => number_format($lat, 7, '.', ''), 'long' => number_format($long, 7, '.', ''),
                        'address' => null, 'battery_per' => null, 'attendance_id' => $attendanceId]);
                }
            }
        }

        return collect($points)->sortBy(fn (AttendanceTrackingPoint $point) => (string) $point->track_time)->values();
    }
}
