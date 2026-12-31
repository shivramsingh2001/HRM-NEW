<?php

namespace App\Services\FieldTracking;

use App\Models\AttendanceTrackingPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Takes a finished month of GPS points out of the database: checks that every employee-day of it is in
 * attendance_tracking_daily, writes the points to compressed files, reads the files back, and only then drops the
 * month's partition (field-tracking:archive-months). Any doubt = exception, and the points stay where they are.
 *
 * Files: storage/app/field-tracking-archive/tenant-<id>/points-YYYY-MM.ndjson.gz (one JSON row per line).
 */
class MonthArchiver
{
    public function __construct(private PointsTable $table, private TrackingDaySummary $summary, private PointFiles $pointFiles) {}

    /** @return list<string> partitions of months before the current month and the $keep months before it, oldest first */
    public function due(int $keep): array
    {
        $firstKept = 'p'.today()->startOfMonth()->subMonths(max(1, $keep))->format('Y_m');

        return array_values(array_filter($this->table->partitions(AttendanceTrackingPoint::table()),
            fn (string $partition) => $partition !== 'p_future' && $partition < $firstKept));
    }

    public function count(string $partition): int
    {
        return (int) DB::selectOne("SELECT COUNT(*) AS points FROM {$this->from($partition)}")->points;
    }

    /**
     * Employee-days of the partition that attendance_tracking_daily does not have in full.
     *
     * @return list<array{tenant_id:int, user_id:int, date:string}>
     */
    public function daysNotSaved(string $partition): array
    {
        $rows = DB::select("SELECT s.tenant_id, s.user_id, s.date
            FROM (SELECT DISTINCT tenant_id, session_id FROM {$this->from($partition)}) x
            JOIN attendance_tracking_sessions s ON s.id = x.session_id AND s.tenant_id = x.tenant_id
            GROUP BY s.tenant_id, s.user_id, s.date");
        $missing = [];
        foreach (collect($rows)->groupBy(fn ($row) => $row->tenant_id.'|'.substr((string) $row->date, 0, 10)) as $key => $people) {
            [$tenantId, $date] = explode('|', (string) $key);
            $users = $people->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            $saved = DB::table('attendance_tracking_daily')->where('tenant_id', $tenantId)->where('date', $date)->pluck('point_count', 'user_id');
            // All points of the day, also those of a night shift that are in the next month.
            $raw = DB::table('attendance_tracking_sessions as s')->join(AttendanceTrackingPoint::table().' as p', 'p.session_id', '=', 's.id')
                ->where('s.tenant_id', $tenantId)->where('p.tenant_id', $tenantId)->where('s.date', $date)->whereIn('s.user_id', $users)
                ->groupBy('s.user_id')->selectRaw('s.user_id, COUNT(*) as points')->pluck('points', 'user_id');
            foreach ($raw as $userId => $points) {
                if ((int) ($saved[$userId] ?? 0) < (int) $points) {
                    $missing[] = ['tenant_id' => (int) $tenantId, 'user_id' => (int) $userId, 'date' => $date];
                }
            }
        }

        return $missing;
    }

    /** @return array{points:int, files:list<string>} */
    public function archive(string $partition): array
    {
        foreach (collect($this->daysNotSaved($partition))->unique(fn (array $d) => $d['tenant_id'].$d['date']) as $day) {
            $this->summary->summarize($day['tenant_id'], $day['date']);
        }
        if ($missing = $this->daysNotSaved($partition)) {
            throw new \RuntimeException(count($missing)." employee-day(s) have no complete daily summary, first: tenant {$missing[0]['tenant_id']} employee {$missing[0]['user_id']} {$missing[0]['date']}");
        }

        $expected = $this->totals($partition);
        $files = [];
        try {
            $files = $this->pointFiles->write($this->from($partition), fn (object $row) => 'points-'.substr((string) $row->track_time, 0, 7), $expected);
            if ($this->totals($partition) != $expected) {
                throw new \RuntimeException('points changed while they were archived');
            }
            $files = $this->pointFiles->finish($files);
            $this->table->dropPartition(AttendanceTrackingPoint::table(), $partition);
        } catch (\Throwable $e) { // the points are still in the database, so these files would only be doubles
            File::delete(array_values($files));
            throw $e;
        }

        return ['points' => array_sum(array_column($expected, 'points')), 'files' => $files];
    }

    /**
     * Archive files of months more than $months back (also those of field-tracking:sweep-sessions).
     *
     * @return list<string>
     */
    public function expiredFiles(int $months): array
    {
        $firstKept = today()->startOfMonth()->subMonths($months)->format('Y-m');

        return array_values(array_filter(File::glob(PointFiles::directory().'/tenant-*/points-*.ndjson*'),
            fn (string $file) => preg_match('/points-(\d{4}-\d{2})(-\d+)?\.ndjson(\.gz)?$/', $file, $m) && $m[1] < $firstKept));
    }

    /** @return array<string, array{points:int, ids:string}> "tenant|points-Y-m" => what the partition holds */
    private function totals(string $partition): array
    {
        $rows = DB::select("SELECT tenant_id, DATE_FORMAT(track_time, '%Y-%m') AS month, COUNT(*) AS points, SUM(id) AS ids FROM {$this->from($partition)} GROUP BY 1, 2 ORDER BY 1, 2");

        return collect($rows)->mapWithKeys(fn ($r) => ["{$r->tenant_id}|points-{$r->month}" => ['points' => (int) $r->points, 'ids' => (string) $r->ids]])->all();
    }

    private function from(string $partition): string
    {
        return $this->table->partitionSql(AttendanceTrackingPoint::table(), $partition);
    }
}
