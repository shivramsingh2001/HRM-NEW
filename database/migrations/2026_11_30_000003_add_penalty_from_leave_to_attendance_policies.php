<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Half-day plan, Phase 3 — Company Policies → "Penalty from leave": a late /
 * early / short-hours half day (or a day the late / early rule made absent)
 * is paid from the employee's leave balance first, in the order chosen, and
 * only becomes a salary cut when no balance is left. Applied by
 * PenaltySettlementService (before payroll is generated, or
 * attendance:settle-penalties).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_policies', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_policies', 'penalty_from_leave')) {
                $table->boolean('penalty_from_leave')->default(false);
            }
            if (! Schema::hasColumn('attendance_policies', 'penalty_leave_order')) {
                $table->string('penalty_leave_order', 255)->nullable(); // leave type ids, comma separated, first used first
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendance_policies', function (Blueprint $table) {
            $table->dropColumn(['penalty_from_leave', 'penalty_leave_order']);
        });
    }
};
