<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A half-day leave counts as 0.5 leave (and, when nothing was worked, 0.5
 * absent) in the monthly attendance rollup — these four counters were INT, so
 * they could only hold whole days. Existing values stay as they are.
 */
return new class extends Migration
{
    private const COLUMNS = ['absent_days', 'paid_leaves', 'unpaid_leaves', 'total_leaves'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('attendance_summaries', $column)) {
                DB::statement("ALTER TABLE `attendance_summaries` MODIFY `{$column}` DECIMAL(6,2) NOT NULL DEFAULT 0");
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('attendance_summaries', $column)) {
                DB::statement("ALTER TABLE `attendance_summaries` MODIFY `{$column}` INT NOT NULL DEFAULT 0");
            }
        }
    }
};
