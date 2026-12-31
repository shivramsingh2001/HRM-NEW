<?php

namespace App\Console\Commands;

use App\Models\AttendanceTrackingPoint;
use App\Services\FieldTracking\MonthArchiver;
use App\Services\FieldTracking\PointsTable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Moves old months of raw GPS points from the database into compressed files (MonthArchiver) and deletes archive files
 * past their time. Both are OFF until config location.raw_months / location.archive_months are set.
 */
class FieldTrackingArchiveMonths extends Command
{
    protected $signature = 'field-tracking:archive-months {--dry-run : only show what would happen}';

    protected $description = 'Archive old months of GPS points to files and drop them from the database.';

    public function handle(MonthArchiver $archiver, PointsTable $points): int
    {
        $dry = (bool) $this->option('dry-run');
        $failed = $this->archiveMonths($archiver, $points, (int) config('location.raw_months'), $dry);
        $this->deleteOldFiles($archiver, (int) config('location.archive_months'), $dry);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function archiveMonths(MonthArchiver $archiver, PointsTable $points, int $keep, bool $dry): bool
    {
        if ($keep < 1) {
            $this->info('LOCATION_RAW_MONTHS is not set: all points stay in the database.');

            return false;
        }
        if ($points->partitions(AttendanceTrackingPoint::table()) === []) {
            $this->warn(AttendanceTrackingPoint::table().' has no monthly partitions: run field-tracking:move-points first.');

            return false;
        }

        foreach ($archiver->due($keep) as $partition) {
            if ($dry) {
                $this->line("{$partition}: {$archiver->count($partition)} point(s) would be archived, ".count($archiver->daysNotSaved($partition)).' employee-day(s) to summarize first.');

                continue;
            }
            try {
                $result = $archiver->archive($partition);
                $this->info("{$partition}: {$result['points']} point(s) archived in ".count($result['files']).' file(s), partition dropped.');
            } catch (\Throwable $e) { // oldest first; stop, so no month is skipped
                report($e);
                $this->error("{$partition}: NOT archived, its points are still in the database. {$e->getMessage()}");

                return true;
            }
        }

        return false;
    }

    private function deleteOldFiles(MonthArchiver $archiver, int $months, bool $dry): void
    {
        if ($months < 1) {
            return;
        }
        $files = $archiver->expiredFiles($months);
        if (! $dry) {
            File::delete($files);
        }
        $this->info(count($files).' archive file(s) older than '.$months.' months '.($dry ? 'would be ' : '').'deleted.');
    }
}
