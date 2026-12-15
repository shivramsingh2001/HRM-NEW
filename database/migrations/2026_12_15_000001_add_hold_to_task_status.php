<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "On Hold" (status `hold`) has been offered and validated by the web and
 * mobile task screens since 2026-09, but tasks.status / task_updates.status
 * never allowed it, so marking a task On Hold failed with
 * "Data truncated for column 'status'". Adds `hold` to both enums.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `tasks` MODIFY `status` ENUM('pending','in_progress','hold','completed','approved','rejected','cancelled') NOT NULL DEFAULT 'pending'");
        DB::statement("ALTER TABLE `task_updates` MODIFY `status` ENUM('pending','in_progress','hold','completed','approved','rejected','cancelled') NULL DEFAULT NULL");
    }

    public function down(): void
    {
        DB::table('tasks')->where('status', 'hold')->update(['status' => 'in_progress']);
        DB::table('task_updates')->where('status', 'hold')->update(['status' => 'in_progress']);
        DB::statement("ALTER TABLE `tasks` MODIFY `status` ENUM('pending','in_progress','completed','approved','rejected','cancelled') NOT NULL DEFAULT 'pending'");
        DB::statement("ALTER TABLE `task_updates` MODIFY `status` ENUM('pending','in_progress','completed','approved','rejected','cancelled') NULL DEFAULT NULL");
    }
};
