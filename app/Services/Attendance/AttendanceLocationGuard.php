<?php

namespace App\Services\Attendance;

use App\Models\AttendanceLocation;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * May this office employee clock in / out where they are standing? One rule for
 * both directions, checked separately each time, so clocking in at one assigned
 * location and out at another is fine. The caller skips this for field
 * employees and approved WFH / travel days.
 */
class AttendanceLocationGuard
{
    private const DEFAULT_RADIUS = 50;

    public function __construct(private EmployeeAttendanceLocations $assigned) {}

    /** @param  string  $direction  'in' | 'out' */
    public function check(User $user, float $lat, float $long, string $direction): LocationCheck
    {
        $ids = $this->assigned->allowedIds($user);

        return $ids ? $this->checkAssigned($user, $ids, $lat, $long, $direction) : $this->checkAny($user, $lat, $long, $direction);
    }

    /** No location assigned: any active, geofenced location of the company. */
    private function checkAny(User $user, float $lat, float $long, string $direction): LocationCheck
    {
        $locations = AttendanceLocation::where('status', 1)->where('geofence_enabled', true)->get();
        if ($locations->isEmpty()) {
            return LocationCheck::allow(); // nothing to check against
        }

        return $this->nearestInRange($locations, $lat, $long) ?? LocationCheck::refuse(
            'no_branch_in_range',
            "You are not within the allowed radius of any branch. Please move closer to your office location to clock {$direction}.",
            ['user_id' => $user->id],
        );
    }

    /** @param  int[]  $ids */
    private function checkAssigned(User $user, array $ids, float $lat, float $long, string $direction): LocationCheck
    {
        $locations = AttendanceLocation::whereIn('id', $ids)->get()->sortBy(fn ($l) => array_search((int) $l->id, $ids, true))->values();
        if ($locations->isEmpty()) {
            return LocationCheck::refuse('branch_not_configured', 'Branch not configured. Please contact admin.',
                ['user_id' => $user->id, 'office_branch' => $ids[0]]);
        }

        [$geofenced, $open] = $locations->partition(fn ($l) => $l->geofence_enabled);

        $match = $this->nearestInRange($geofenced, $lat, $long);
        if ($match) {
            return $match;
        }
        if ($open->isNotEmpty()) {
            return LocationCheck::allow($open->first()); // geofencing off for this location = anywhere
        }

        $nearest = $this->byDistance($geofenced, $lat, $long)->first();
        if (! $nearest) {
            return LocationCheck::refuse('branch_coordinates_missing', 'Attendance location coordinates not configured. Please contact admin.',
                ['branch_id' => $locations[0]->id, 'branch_name' => $locations[0]->name]);
        }

        [$location, $distance] = $nearest;
        $radius = $this->radius($location);
        $which = $locations->count() > 1 ? 'nearest assigned location' : 'assigned branch';

        return LocationCheck::refuse(
            'location_out_of_bounds',
            'You are '.round($distance)." meters away from your {$which} '{$location->name}'. Maximum allowed distance for clock {$direction} is {$radius} meters. Please move closer to the office to clock {$direction}.",
            [
                'distance' => round($distance, 2),
                'max_allowed' => $radius,
                'branch_lat' => $location->latitude,
                'branch_long' => $location->longitude,
                'branch_name' => $location->name,
                'assigned_locations' => $ids,
            ],
        );
    }

    /** @param  Collection<int, AttendanceLocation>  $locations */
    private function nearestInRange(Collection $locations, float $lat, float $long): ?LocationCheck
    {
        $hit = $this->byDistance($locations, $lat, $long)->first(fn ($pair) => $pair[1] <= $this->radius($pair[0]));

        return $hit ? LocationCheck::allow($hit[0], $hit[1]) : null;
    }

    /**
     * Locations that have coordinates, nearest first.
     *
     * @param  Collection<int, AttendanceLocation>  $locations
     * @return Collection<int, array{0: AttendanceLocation, 1: float}>
     */
    private function byDistance(Collection $locations, float $lat, float $long): Collection
    {
        return $locations->filter(fn ($l) => $l->latitude && $l->longitude)
            ->map(fn ($l) => [$l, self::metres($l->latitude, $l->longitude, $lat, $long)])
            ->sortBy(fn ($pair) => $pair[1])->values();
    }

    private function radius(AttendanceLocation $location): int
    {
        return $location->radius ?? self::DEFAULT_RADIUS;
    }

    /** Great-circle distance in metres. */
    public static function metres(float $lat1, float $long1, float $lat2, float $long2): float
    {
        [$lat1, $long1, $lat2, $long2] = array_map('deg2rad', [$lat1, $long1, $lat2, $long2]);
        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($long2 - $long1) / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
