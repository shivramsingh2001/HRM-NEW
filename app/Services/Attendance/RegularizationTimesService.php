<?php

namespace App\Services\Attendance;

use App\Models\AttendancePunch;
use App\Models\AttendanceRegularization;
use Carbon\Carbon;

/**
 * Times shown next to a regularization request (web list, mobile employee /
 * manager lists): the shift timing of that day and what was actually punched
 * before the request (for an approved request, the punches it replaced —
 * they are voided, never deleted).
 */
class RegularizationTimesService
{
    public function __construct(private TenantShiftResolver $shifts) {}

    /**
     * @param  iterable<AttendanceRegularization>  $regularizations
     * @return array<int, array{shift_start: ?string, shift_end: ?string, punched_in: ?string, punched_out: ?string, punched_out_next_day: bool}> keyed by request id
     */
    public function forList(iterable $regularizations): array
    {
        $out = [];
        foreach ($regularizations as $reg) {
            $out[(int) $reg->id] = $this->forOne($reg);
        }

        return $out;
    }

    /** @return array{shift_start: ?string, shift_end: ?string, punched_in: ?string, punched_out: ?string, punched_out_next_day: bool} */
    public function forOne(AttendanceRegularization $reg): array
    {
        return $this->forRow((int) $reg->id, (int) $reg->tenant_id, (int) $reg->user_id, (string) $reg->date,
            $reg->user_shift_id ? (int) $reg->user_shift_id : null, (string) $reg->status);
    }

    /**
     * Times are wall-clock "H:i:s" (the same format as the request's in_time / out_time).
     *
     * @return array{shift_start: ?string, shift_end: ?string, punched_in: ?string, punched_out: ?string, punched_out_next_day: bool}
     */
    public function forRow(int $id, int $tenantId, int $userId, string $date, ?int $userShiftId, string $status): array
    {
        // Extra information only — a failure here must never break the list it is added to.
        try {
            return $this->lookup($id, $tenantId, $userId, $date, $userShiftId, $status);
        } catch (\Throwable $e) {
            report($e);

            return ['shift_start' => null, 'shift_end' => null, 'punched_in' => null, 'punched_out' => null, 'punched_out_next_day' => false];
        }
    }

    /** @return array{shift_start: ?string, shift_end: ?string, punched_in: ?string, punched_out: ?string, punched_out_next_day: bool} */
    private function lookup(int $id, int $tenantId, int $userId, string $date, ?int $userShiftId, string $status): array
    {
        $date = Carbon::parse($date)->toDateString();

        $instances = $this->shifts->instancesForUserDate($userId, $tenantId, $date);
        $target = $userShiftId
            ? $instances->first(fn ($i) => (int) $i['user_shift_id'] === $userShiftId)
            : null;
        $shift = ($target ?? $instances->first())['shift'] ?? $this->shifts->forUserDate($userId, $tenantId, $date);

        $punches = AttendancePunch::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->where('date', $date)
            ->when(
                $status === 'approved',
                fn ($q) => $q->where('status', 'void')->where('void_reason', 'Replaced by regularization #'.$id),
                fn ($q) => $q->where('status', 'active'),
            )
            ->when($userShiftId, fn ($q) => $q->where('user_shift_id', $userShiftId))
            ->orderBy('punched_at')
            ->get(['direction', 'punched_at']);

        $in = $punches->firstWhere('direction', 'in');
        $lastOut = $punches->where('direction', 'out')->last();
        $hasShift = $shift && $shift->start_time && $shift->end_time;

        return [
            'shift_start' => $hasShift ? Carbon::parse((string) $shift->start_time)->format('H:i:s') : null,
            'shift_end' => $hasShift ? Carbon::parse((string) $shift->end_time)->format('H:i:s') : null,
            'punched_in' => $in ? Carbon::parse((string) $in->punched_at)->format('H:i:s') : null,
            'punched_out' => $lastOut ? Carbon::parse((string) $lastOut->punched_at)->format('H:i:s') : null,
            'punched_out_next_day' => $lastOut && Carbon::parse((string) $lastOut->punched_at)->toDateString() > $date,
        ];
    }

    /** "19:00:00" → "07:00 PM" (web display). */
    public static function clock(?string $time): ?string
    {
        return $time ? Carbon::parse($time)->format('h:i A') : null;
    }
}
