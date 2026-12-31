<?php

namespace App\Services\FieldTracking;

use App\Models\AttendanceTrackingPoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Farewell to attendance_tracks, the GPS table used until 2026-10-01. Its points were copied into
 * attendance_tracking_sessions / _points; this checks that, writes the table to files and drops it
 * (field-tracking:retire-legacy). Files: tenant-<id>/legacy-tracks.ndjson.gz (PointFiles).
 */
class LegacyTracks
{
    public function __construct(private PointFiles $pointFiles) {}

    public function exists(string $table): bool
    {
        return Schema::hasTable($table);
    }

    /**
     * Attendance days with more different points in the old table than the new tables have (counted in the points, or in
     * attendance_tracking_daily when those are archived already).
     *
     * @return array{days:int, missing:list<array{attendance_id:int, old:int, new:int}>}
     */
    public function compare(string $table): array
    {
        $old = DB::table($table)->groupBy('attendance_id')
            ->selectRaw('attendance_id, COUNT(DISTINCT track_time, lat, `long`) as points')->pluck('points', 'attendance_id');
        $missing = [];
        foreach ($old->chunk(1000) as $days) {
            $ids = $days->keys()->all();
            $points = DB::table('attendance_tracking_sessions as s')
                ->join(AttendanceTrackingPoint::table().' as p', fn ($join) => $join->on('p.session_id', '=', 's.id')->on('p.tenant_id', '=', 's.tenant_id'))
                ->whereIn('s.attendance_id', $ids)->groupBy('s.attendance_id')->selectRaw('s.attendance_id, COUNT(*) as points')->pluck('points', 'attendance_id');
            $saved = DB::table('attendance_tracking_daily as d')
                ->join('attendances as a', fn ($join) => $join->on('a.user_id', '=', 'd.user_id')->on('a.date', '=', 'd.date')->on('a.tenant_id', '=', 'd.tenant_id'))
                ->whereIn('a.id', $ids)->pluck('d.point_count', 'a.id');
            foreach ($days as $attendanceId => $count) {
                $new = max((int) ($points[$attendanceId] ?? 0), (int) ($saved[$attendanceId] ?? 0));
                if ($new < (int) $count) {
                    $missing[] = ['attendance_id' => (int) $attendanceId, 'old' => (int) $count, 'new' => $new];
                }
            }
        }

        return ['days' => $old->count(), 'missing' => $missing];
    }

    /** @return array{points:int, files:list<string>} */
    public function archiveAndDrop(string $table): array
    {
        $from = '`'.str_replace('`', '', $table).'`';
        $totals = fn () => collect(DB::select("SELECT IFNULL(tenant_id, 0) AS tenant, COUNT(*) AS points, SUM(id) AS ids FROM {$from} GROUP BY 1"))
            ->mapWithKeys(fn ($r) => ["{$r->tenant}|legacy-tracks" => ['points' => (int) $r->points, 'ids' => (string) $r->ids]])->all();
        $expected = $totals();
        $files = [];
        try {
            $files = $this->pointFiles->write($from, fn () => 'legacy-tracks', $expected);
            if ($totals() != $expected) {
                throw new \RuntimeException("{$table} changed meanwhile: something still writes to it");
            }
            $files = $this->pointFiles->finish($files);
            Schema::drop($table);
        } catch (\Throwable $e) { // the table is still there, so these files would only be doubles
            File::delete(array_values($files));
            throw $e;
        }

        return ['points' => array_sum(array_column($expected, 'points')), 'files' => $files];
    }
}
