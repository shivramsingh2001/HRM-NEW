<?php

namespace App\Console\Commands;

use App\Services\FieldTracking\LegacyTracks;
use Illuminate\Console\Command;

/** One time, by hand: checks the old attendance_tracks table against the new ones; only --drop archives and removes it. */
class FieldTrackingRetireLegacy extends Command
{
    protected $signature = 'field-tracking:retire-legacy
                            {--table=attendance_tracks : the old table}
                            {--drop : write the table to compressed files and drop it (asks first)}
                            {--accept-missing : drop although some days are not complete in the new tables; the files have them}';

    protected $description = 'Check, archive and drop the old GPS table attendance_tracks.';

    public function handle(LegacyTracks $legacy): int
    {
        $table = (string) $this->option('table');
        if (! $legacy->exists($table)) {
            $this->info("{$table} does not exist (any more).");

            return self::SUCCESS;
        }

        ['days' => $days, 'missing' => $missing] = $legacy->compare($table);
        $this->info("{$table}: {$days} attendance day(s), ".count($missing).' not complete in the new tables.');
        if ($missing) {
            $this->table(['Attendance id', 'Points in old table', 'In new tables'], array_slice($missing, 0, 20));
        }
        if (! $this->option('drop')) {
            $this->line('Nothing changed. Add --drop to archive and remove the table.');

            return $missing ? self::FAILURE : self::SUCCESS;
        }
        if ($missing && ! $this->option('accept-missing')) {
            $this->error('Not dropped. Copy these days first, or add --accept-missing: then only the archive files have them.');

            return self::FAILURE;
        }
        if (! $this->confirm("Archive {$table} to files and then drop it?")) {
            return self::FAILURE;
        }

        try {
            $result = $legacy->archiveAndDrop($table);
        } catch (\Throwable $e) {
            report($e);
            $this->error("{$table} was NOT dropped. {$e->getMessage()}");

            return self::FAILURE;
        }
        $this->info("{$result['points']} point(s) archived in ".count($result['files'])." file(s), {$table} dropped.");
        array_map(fn (string $file) => $this->line($file), $result['files']);

        return self::SUCCESS;
    }
}
