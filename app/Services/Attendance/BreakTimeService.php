<?php

namespace App\Services\Attendance;

use App\Services\FeatureService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Break time from alternating punches (In → Out → In → Out …): a break is the
 * gap between one session's Out and the next session's In, using the same
 * pairing as worked hours (PunchSessionCalculator::pairSessions()).
 *
 * Shown on /team/members only when the company has the biometric module and
 * "Allow multiple punches" on — without multiple punches a day has one pair,
 * so there is never a break. Every active punch of the day counts, whatever
 * its source (biometric, mobile, web).
 */
class BreakTimeService
{
    public function __construct(
        private PunchSessionCalculator $sessions,
        private FeatureService $features,
    ) {
    }

    /** Biometric module on AND "Allow multiple punches" on. */
    public function enabledFor(int $tenantId): bool
    {
        return $this->features->enabled($tenantId, 'attendance_biometric')
            && (bool) DB::table('tenants')->where('id', $tenantId)->value('allow_multiple_punches');
    }

    /**
     * Breaks of many employees on one date, from one query.
     *
     * @param  list<int>  $userIds
     * @param  array<int, Carbon|null>  $shiftEnds  user id => that day's scheduled shift end
     *                                               (local time); used only for "on break now"
     * @return array<int, array{break_minutes:int, break_count:int, breaks:list<array{start:string,end:string,minutes:int}>, on_break_since:?string, needs_review:bool, span_minutes:?int}>
     */
    public function forUsersOnDate(int $tenantId, array $userIds, string $date, array $shiftEnds = [], ?Carbon $now = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $punches = DB::table('attendance_punches')
            ->where('tenant_id', $tenantId)
            ->whereIn('user_id', $userIds)
            ->where('date', $date)
            ->where('status', 'active')
            ->orderBy('punched_at')
            ->get(['user_id', 'direction', 'punched_at', 'timezone'])
            ->groupBy('user_id');

        $out = [];
        foreach ($punches as $userId => $rows) {
            $out[(int) $userId] = $this->summarise($rows, $date, $shiftEnds[(int) $userId] ?? null, $now);
        }

        return $out;
    }

    /**
     * One employee-day: pure, no DB (unit-tested).
     *
     * @param  Collection<array-key, mixed>  $punches  ->direction, ->punched_at (local), optional ->timezone
     * @return array{break_minutes:int, break_count:int, breaks:list<array{start:string,end:string,minutes:int}>, on_break_since:?string, needs_review:bool, span_minutes:?int}
     */
    public function summarise(Collection $punches, string $date, ?Carbon $shiftEnd = null, ?Carbon $now = null): array
    {
        $paired = $this->sessions->pairSessions($punches);
        $sessions = $paired['sessions'];

        // Starts of the sessions after the first: closed ones, plus the open one
        // (back from a break and still working) — each follows a break.
        $starts = array_column($sessions, 'in');
        if ($paired['open_session'] && $paired['open_in']) {
            $starts[] = $paired['open_in'];
        }

        $breaks = [];
        for ($i = 1; $i < count($starts); $i++) {
            $start = $sessions[$i - 1]['out'];
            $end = $starts[$i];
            if ($end->greaterThan($start)) {
                $breaks[] = [
                    'start' => $start->format('Y-m-d H:i:s'),
                    'end' => $end->format('Y-m-d H:i:s'),
                    'minutes' => (int) floor($start->diffInSeconds($end) / 60),
                ];
            }
        }

        // Out on a break right now: today, last session closed, still inside the shift.
        $onBreakSince = null;
        $last = $sessions[count($sessions) - 1] ?? null;
        if ($last && ! $paired['open_session'] && $shiftEnd) {
            $tz = $punches->last()->timezone ?? null;
            $now = $now ?? Carbon::now($tz ?: config('app.timezone'));
            $nowLocal = Carbon::parse($now->format('Y-m-d H:i:s'));
            if ($nowLocal->toDateString() === $date && $nowLocal->lessThan($shiftEnd) && $last['out']->lessThan($shiftEnd)) {
                $onBreakSince = $last['out']->format('Y-m-d H:i:s');
            }
        }

        $first = $paired['first_clock_in'];
        $lastOut = $paired['last_clock_out'];

        return [
            'break_minutes' => array_sum(array_column($breaks, 'minutes')),
            'break_count' => count($breaks),
            'breaks' => $breaks,
            'on_break_since' => $onBreakSince,
            'needs_review' => (bool) $paired['needs_review'],
            // first In → last Out ("In office"), null while a session is open
            'span_minutes' => ($first && $lastOut) ? (int) floor($first->diffInSeconds($lastOut) / 60) : null,
        ];
    }
}
