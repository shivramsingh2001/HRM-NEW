<?php

namespace App\Console\Commands;

use App\Models\AttendanceTrackingPoint;
use App\Services\FieldTracking\PointsTable;
use Illuminate\Console\Command;

/**
 * Copies the GPS points into a partitioned table, usually in its own database (steps: docs/modules.md, Field Tracking).
 * Safe while phones are sending and safe to repeat: it only adds what is missing. Never deletes from or drops the old table.
 */
class FieldTrackingMovePoints extends Command
{
    protected $signature = 'field-tracking:move-points
                            {--from=attendance_tracking_points : the table to copy}
                            {--to=hrm_tracking.attendance_tracking_points : the new table, made when missing}
                            {--chunk=20000 : points per step}
                            {--pause=100 : milliseconds to wait after each step, to spare a busy server}
                            {--verify : copy nothing, only compare the two tables}';

    protected $description = 'Copy the GPS points into a table with monthly partitions, then compare both.';

    public function handle(PointsTable $points): int
    {
        [$from, $to] = [(string) $this->option('from'), (string) $this->option('to')];
        if ($points->split($from) === $points->split($to) || ! $points->exists($from)) {
            $this->error("Cannot copy {$from} to {$to}: same table, or {$from} does not exist.");

            return self::INVALID;
        }
        if (! $points->databaseExists($to)) {
            $database = $points->split($to)[0];
            $this->error("Database {$database} does not exist, or this MySQL user has no rights on it. As MySQL root:");
            $this->line("CREATE DATABASE {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
            $this->line("GRANT ALL PRIVILEGES ON {$database}.* TO '".config('database.connections.'.config('database.default').'.username')."'@'localhost';");

            return self::FAILURE;
        }

        $verify = (bool) $this->option('verify');
        if (! $points->exists($to)) {
            if ($verify) {
                $this->error("{$to} does not exist yet.");

                return self::FAILURE;
            }
            $points->createPartitioned($from, $to, 3);
            $this->info("Created {$to}.");
        }

        if (! $verify) {
            $switched = $points->split(AttendanceTrackingPoint::table()) === $points->split($to);
            if (! $switched) {
                $points->reserveIds($from, $to);
            }
            $copied = $points->copy($from, $to, max(100, (int) $this->option('chunk')), function (int $copied, int $id) {
                $this->output->write("\r{$copied} copied, up to id {$id}   ");
                usleep(max(0, (int) $this->option('pause')) * 1000);
            });
            $this->newLine();
            $this->info("{$copied} point(s) copied from {$from} to {$to}.");
        }

        return $this->report($points->compare($from, $to));
    }

    /** @param list<array{month:string, source:int, target:int, same:bool}> $months */
    private function report(array $months): int
    {
        $this->table(['Month', 'Old table', 'New table', ''], array_map(fn (array $m) => [$m['month'], $m['source'], $m['target'], $m['same'] ? 'same' : 'DIFFERENT'], $months));
        if (collect($months)->every('same')) {
            $this->info('Both tables hold the same points.');

            return self::SUCCESS;
        }
        $this->error('Not the same. Phones may have sent points meanwhile: run it once more. If the new table has more, field-tracking:sweep-sessions deleted old points from the old one since the copy.');

        return self::FAILURE;
    }
}
