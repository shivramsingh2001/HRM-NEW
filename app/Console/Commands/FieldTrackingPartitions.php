<?php

namespace App\Console\Commands;

use App\Models\AttendanceTrackingPoint;
use App\Services\FieldTracking\PointsTable;
use Illuminate\Console\Command;

/** Keeps monthly partitions ready ahead of time. Does nothing while the points table is not partitioned. */
class FieldTrackingPartitions extends Command
{
    protected $signature = 'field-tracking:partitions {--months=3 : months to have ready after the current one}';

    protected $description = 'Create the coming months\' partitions of the GPS points table.';

    public function handle(PointsTable $points): int
    {
        $table = AttendanceTrackingPoint::table();
        if ($points->partitions($table) === []) {
            $this->info("{$table} has no partitions, nothing to do.");

            return self::SUCCESS;
        }

        $new = $points->addMonths($table, max(1, (int) $this->option('months')));
        $this->info("{$table}: ".($new ? 'added '.implode(', ', $new) : 'partitions are ready').'.');

        return self::SUCCESS;
    }
}
