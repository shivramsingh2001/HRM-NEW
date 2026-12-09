<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Half-day plan, Phase 2 — one place for "this day is paid back":
 *   waiver      — HR excuses the day (late / early / short-hours half day, absent): paid in full;
 *   leave_debit — the unpaid part is taken from a leave balance instead of salary.
 * Written only through App\Services\Attendance\DayAdjustmentService (period lock,
 * leave ledger, audit). Payroll (both engines) pays the adjusted fraction back
 * and the late / early deduction skips the day. Undo deletes the row (the audit
 * log keeps the history), so a day has at most one adjustment.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendance_day_adjustments')) {
            return;
        }
        Schema::create('attendance_day_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->enum('type', ['waiver', 'leave_debit']);
            $table->decimal('fraction', 3, 2);                       // 0.50 or 1.00 of a day
            $table->unsignedBigInteger('leave_type_id')->nullable();  // leave_debit only
            $table->unsignedBigInteger('leave_transaction_id')->nullable(); // the 'sub' ledger row
            $table->string('reason', 500)->nullable();
            $table->enum('source', ['hr', 'auto', 'request'])->default('hr');
            $table->unsignedBigInteger('request_id')->nullable();     // a future waiver request
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'date'], 'uniq_day_adjustment');
            $table->index(['tenant_id', 'date'], 'idx_day_adjustment_tenant_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_day_adjustments');
    }
};
