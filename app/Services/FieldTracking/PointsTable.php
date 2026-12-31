<?php

namespace App\Services\FieldTracking;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monthly partitions of the GPS points table and moving the points into another database on the same MySQL server
 * (field-tracking:partitions, field-tracking:move-points). Table names may be "database.table".
 */
class PointsTable
{
    /** New points of the new table get ids this far above the old table's, so points still copied afterwards never clash. */
    private const ID_GAP = 50_000_000;

    /** Copied again on every run: a point can be committed after one with a higher id. */
    private const OVERLAP = 50_000;

    /** Months older than this share the first partition. */
    private const MAX_MONTHS_BACK = 36;

    /** @return array{0:string, 1:string} [database, table] */
    public function split(string $table): array
    {
        if (! preg_match('/^\w+(\.\w+)?$/', $table)) {
            throw new \InvalidArgumentException("Not a table name: {$table}");
        }
        $parts = explode('.', $table);

        return count($parts) === 2 ? [$parts[0], $parts[1]] : [(string) DB::getDatabaseName(), $parts[0]];
    }

    public function databaseExists(string $table): bool
    {
        return DB::table('information_schema.SCHEMATA')->where('SCHEMA_NAME', $this->split($table)[0])->exists();
    }

    public function exists(string $table): bool
    {
        [$database, $name] = $this->split($table);

        return DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', $name)->exists();
    }

    /** @return list<string> partition names, oldest first; empty = not partitioned */
    public function partitions(string $table): array
    {
        [$database, $name] = $this->split($table);

        return DB::table('information_schema.PARTITIONS')->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', $name)
            ->whereNotNull('PARTITION_NAME')->orderBy('PARTITION_ORDINAL_POSITION')->pluck('PARTITION_NAME')->map(fn ($p) => (string) $p)->values()->all();
    }

    /**
     * Makes the partitions of the coming months. Points of a month without its own partition are kept in p_future.
     *
     * @return list<string> the new partitions
     */
    public function addMonths(string $table, int $ahead): array
    {
        $months = array_values(array_filter($this->partitions($table), fn (string $p) => $p !== 'p_future'));
        if ($months === []) {
            return [];
        }
        $next = Carbon::createFromFormat('!Y_m', substr((string) end($months), 1))->addMonth();
        $new = $this->monthPartitions($next, today()->startOfMonth()->addMonths($ahead));
        if ($new !== []) {
            DB::statement('SET SESSION lock_wait_timeout = 15'); // busy: give up and try tomorrow, never hold up the phones
            DB::statement("ALTER TABLE {$this->quoted($table)} REORGANIZE PARTITION p_future INTO (".implode(', ', $new).', PARTITION p_future VALUES LESS THAN MAXVALUE)');
        }

        return array_keys($new);
    }

    /** Deletes the points of one month at once. Only MonthArchiver calls this, after the month is safely in files. */
    public function dropPartition(string $table, string $partition): void
    {
        $this->partitionSql($table, $partition); // checks the name
        DB::statement('SET SESSION lock_wait_timeout = 15');
        DB::statement("ALTER TABLE {$this->quoted($table)} DROP PARTITION `{$partition}`");
    }

    /** `database`.`table` PARTITION (`name`) for a FROM clause. */
    public function partitionSql(string $table, string $partition): string
    {
        if (! preg_match('/^p\d{4}_\d{2}$/', $partition)) {
            throw new \InvalidArgumentException("Not a month partition: {$partition}");
        }

        return "{$this->quoted($table)} PARTITION (`{$partition}`)";
    }

    /** An empty copy of $source with one partition per month. MySQL needs track_time in every unique key for that. */
    public function createPartitioned(string $source, string $target, int $ahead): void
    {
        $oldest = DB::table($source)->min('track_time');
        $first = Carbon::parse($oldest ?? now())->startOfMonth()->max(today()->startOfMonth()->subMonths(self::MAX_MONTHS_BACK));
        $partitions = implode(', ', $this->monthPartitions($first, today()->startOfMonth()->addMonths($ahead)));

        DB::statement("CREATE TABLE {$this->quoted($target)} LIKE {$this->quoted($source)}");
        DB::statement("ALTER TABLE {$this->quoted($target)}
            DROP PRIMARY KEY, ADD PRIMARY KEY (id, track_time),
            DROP INDEX atp_session_point_uq, ADD UNIQUE KEY atp_session_point_uq (tenant_id, session_id, point_id, track_time)");
        DB::statement("ALTER TABLE {$this->quoted($target)} PARTITION BY RANGE (TO_DAYS(track_time)) ({$partitions}, PARTITION p_future VALUES LESS THAN MAXVALUE)");
    }

    /** Before the switch: new points of $target start far above every id of $source. */
    public function reserveIds(string $source, string $target): void
    {
        $next = (int) DB::table($source)->max('id') + self::ID_GAP;
        DB::statement("ALTER TABLE {$this->quoted($target)} AUTO_INCREMENT = {$next}");
    }

    /**
     * Copies the points $target does not have yet, oldest id first; stop and start again at any time.
     *
     * @param  callable(int $copied, int $id): void  $progress  after every chunk
     * @return int points copied
     */
    public function copy(string $source, string $target, int $chunk, callable $progress): int
    {
        // No locks on the old table while the phones keep writing to it.
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $last = (int) DB::table($source)->max('id');
        $id = max(0, (int) DB::table($target)->where('id', '<=', $last)->max('id') - self::OVERLAP);
        $columns = implode(', ', array_map(fn (string $c) => "`{$c}`", array_column(DB::select("SHOW COLUMNS FROM {$this->quoted($source)}"), 'Field')));
        $copied = 0;

        while ($id < $last) {
            $upTo = (int) DB::query()->fromSub(DB::table($source)->select('id')->where('id', '>', $id)->orderBy('id')->limit($chunk), 'c')->max('id');
            if ($upTo === 0) {
                break;
            }
            $copied += DB::affectingStatement("INSERT IGNORE INTO {$this->quoted($target)} ({$columns})
                SELECT {$columns} FROM {$this->quoted($source)} WHERE id > ? AND id <= ?", [$id, $upTo]);
            $id = $upTo;
            $progress($copied, $id);
        }

        return $copied;
    }

    /**
     * Points per month in both tables, only ids the old table can have.
     *
     * @return list<array{month:string, source:int, target:int, same:bool}>
     */
    public function compare(string $source, string $target): array
    {
        $last = (int) DB::table($source)->max('id');
        $count = fn (string $table) => DB::table($table)->where('id', '<=', $last)
            ->groupByRaw("DATE_FORMAT(track_time, '%Y-%m')")
            ->selectRaw("DATE_FORMAT(track_time, '%Y-%m') as month, COUNT(*) as points, SUM(id) as ids, SUM(lat) as lats, SUM(`long`) as longs")
            ->get()->keyBy('month');
        [$old, $new] = [$count($source), $count($target)];

        return $old->keys()->merge($new->keys())->unique()->sort()->values()->map(fn ($month) => [
            'month' => (string) $month,
            'source' => (int) ($old[$month]->points ?? 0),
            'target' => (int) ($new[$month]->points ?? 0),
            'same' => isset($old[$month], $new[$month]) && (array) $old[$month] === (array) $new[$month],
        ])->all();
    }

    /** @return array<string, string> partition name => its SQL */
    private function monthPartitions(Carbon $first, Carbon $last): array
    {
        $partitions = [];
        for ($month = $first->copy(); $month->lte($last); $month->addMonth()) {
            $name = 'p'.$month->format('Y_m');
            $partitions[$name] = "PARTITION {$name} VALUES LESS THAN (TO_DAYS('{$month->copy()->addMonth()->toDateString()}'))";
        }

        return $partitions;
    }

    private function quoted(string $table): string
    {
        [$database, $name] = $this->split($table);

        return "`{$database}`.`{$name}`";
    }
}
