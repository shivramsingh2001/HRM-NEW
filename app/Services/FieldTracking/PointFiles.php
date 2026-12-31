<?php

namespace App\Services\FieldTracking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Compressed archive files of GPS rows, one JSON row per line: storage/app/field-tracking-archive/tenant-<id>/<name>.ndjson.gz.
 * Written as .part, read back and compared, and only then given their final name. Used by MonthArchiver and LegacyTracks.
 */
class PointFiles
{
    private const CHUNK = 5000;

    /** Files kept open at once; a system allows only some hundred. */
    private const MAX_OPEN = 100;

    public static function directory(?int $tenantId = null): string
    {
        return storage_path('app/field-tracking-archive'.($tenantId === null ? '' : "/tenant-{$tenantId}"));
    }

    /**
     * Writes all rows of $from (an SQL table expression with id and tenant_id) and checks the files against $expected.
     *
     * @param  callable(object $row): string  $name  file name of a row, without extension
     * @param  array<string, array{points:int, ids:string}>  $expected  "tenant|name" => rows and sum of their ids
     * @return array<string, string> "tenant|name" => checked .part file; give them to finish() or File::delete() them
     */
    public function write(string $from, callable $name, array $expected): array
    {
        [$files, $open, $after] = [[], [], 0];
        try {
            while ($rows = DB::select("SELECT * FROM {$from} WHERE id > ? ORDER BY id LIMIT ".self::CHUNK, [$after])) {
                $lines = [];
                foreach ($rows as $row) {
                    $key = (int) $row->tenant_id.'|'.$name($row);
                    $lines[$key] ??= '';
                    $lines[$key] .= json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n"; // .= in place: much faster than a = a.b
                }
                foreach ($lines as $key => $text) {
                    if (! isset($files[$key])) {
                        [$tenantId, $file] = explode('|', $key);
                        File::ensureDirectoryExists(self::directory((int) $tenantId));
                        $files[$key] = self::directory((int) $tenantId)."/{$file}.ndjson.gz.part";
                        File::delete($files[$key]); // left over from a run that was killed
                    }
                    if (! isset($open[$key]) && count($open) >= self::MAX_OPEN) {
                        array_map('gzclose', $open);
                        $open = [];
                    }
                    $open[$key] ??= gzopen($files[$key], 'ab6') ?: throw new \RuntimeException("Could not open {$files[$key]}");
                    if (gzwrite($open[$key], $text) !== strlen($text)) {
                        throw new \RuntimeException("Could not write {$files[$key]} (disk full?)");
                    }
                }
                $after = (int) $rows[count($rows) - 1]->id;
            }
            foreach ($open as $key => $file) {
                unset($open[$key]);
                gzclose($file) ?: throw new \RuntimeException("Could not finish {$files[$key]} (disk full?)");
            }
            $this->check($files, $name, $expected);
        } catch (\Throwable $e) {
            array_map('gzclose', $open);
            File::delete(array_values($files));
            throw $e;
        }

        return $files;
    }

    /**
     * Gives the checked files their final names, never over an earlier archive (…-2.ndjson.gz then).
     *
     * @param  array<string, string>  $files
     * @return list<string>
     */
    public function finish(array $files): array
    {
        $done = [];
        foreach ($files as $part) {
            $path = substr($part, 0, -strlen('.ndjson.gz.part'));
            for ($n = 2, $final = "{$path}.ndjson.gz"; file_exists($final); $n++) {
                $final = "{$path}-{$n}.ndjson.gz";
            }
            if (! rename($part, $final)) {
                File::delete([...$done, ...array_values($files)]);
                throw new \RuntimeException("Could not write {$final}");
            }
            $done[] = $final;
        }

        return $done;
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, array{points:int, ids:string}>  $expected
     */
    private function check(array $files, callable $name, array $expected): void
    {
        $found = [];
        foreach ($files as $key => $path) {
            [$points, $ids] = [0, 0];
            $file = gzopen($path, 'rb') ?: throw new \RuntimeException("Could not read {$path}");
            while (($line = gzgets($file)) !== false) {
                $row = json_decode($line, false, 8, JSON_THROW_ON_ERROR);
                if ($key !== (int) $row->tenant_id.'|'.$name($row)) {
                    throw new \RuntimeException("Wrong row in {$path}");
                }
                $points++;
                $ids += (int) $row->id;
            }
            gzclose($file);
            $found[$key] = ['points' => $points, 'ids' => (string) $ids];
        }
        if ($found != $expected) {
            throw new \RuntimeException('the archive files do not match the database');
        }
    }
}
