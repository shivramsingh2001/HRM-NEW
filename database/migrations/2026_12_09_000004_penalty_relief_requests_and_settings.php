<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Half-day plan, Phases 4–7 (2026-12-09).
 *
 *  attendance_policies (Company Policies → "Late waiver & short leave" card and
 *  the "Penalty from leave" card), all OFF by default:
 *    late_waiver_enabled / late_waiver_monthly_cap   — employees ask to excuse a late / early day
 *    short_leave_enabled / short_leave_minutes / short_leave_monthly_count
 *                                                    — approved minutes stop a day counting late / early
 *    auto_adjust_absent_from_leave                   — plain absent days also paid from leave at settlement
 *    penalty_notifications / fix_reminder_days       — push "tap to fix", "1 late left", month-end reminder
 *
 *  attendance_day_requests — the employee's late-waiver and short-leave requests
 *  (DayRequestService; approval workflow type "day_request").
 *
 *  attendance_day_adjustments.type gains 'keep' — HR's "Keep the deduction"
 *  on Penalty Review: the day stays a salary cut and settlement never takes it
 *  from leave. Payroll ignores 'keep' rows (DayAdjustmentService::forMonth).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_policies', function (Blueprint $table) {
            $columns = [
                'late_waiver_enabled' => fn () => $table->boolean('late_waiver_enabled')->default(false),
                'late_waiver_monthly_cap' => fn () => $table->unsignedTinyInteger('late_waiver_monthly_cap')->default(2),
                'short_leave_enabled' => fn () => $table->boolean('short_leave_enabled')->default(false),
                'short_leave_minutes' => fn () => $table->unsignedSmallInteger('short_leave_minutes')->default(120),
                'short_leave_monthly_count' => fn () => $table->unsignedTinyInteger('short_leave_monthly_count')->default(2),
                'auto_adjust_absent_from_leave' => fn () => $table->boolean('auto_adjust_absent_from_leave')->default(false),
                'penalty_notifications' => fn () => $table->boolean('penalty_notifications')->default(false),
                'fix_reminder_days' => fn () => $table->unsignedTinyInteger('fix_reminder_days')->default(3),
            ];
            foreach ($columns as $name => $add) {
                if (! Schema::hasColumn('attendance_policies', $name)) {
                    $add();
                }
            }
        });

        if (! Schema::hasTable('attendance_day_requests')) {
            Schema::create('attendance_day_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('user_id');
                $table->date('date');
                $table->enum('kind', ['late_waiver', 'short_leave']);
                $table->enum('side', ['late', 'early'])->nullable();          // short leave: arrive late / leave early
                $table->unsignedSmallInteger('minutes')->nullable();          // short leave only
                $table->string('reason', 500)->nullable();
                $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->string('decision_remarks', 500)->nullable();
                $table->unsignedBigInteger('adjustment_id')->nullable();      // late waiver: the waiver it created
                $table->unsignedBigInteger('created_by')->nullable();         // set when HR raises it on behalf
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'date'], 'idx_day_requests_tenant_status');
                $table->index(['user_id', 'date'], 'idx_day_requests_user_date');
            });
        }

        if (DB::getDriverName() === 'mysql' && Schema::hasTable('attendance_day_adjustments')) {
            DB::statement("ALTER TABLE attendance_day_adjustments MODIFY type ENUM('waiver','leave_debit','keep') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && Schema::hasTable('attendance_day_adjustments')) {
            DB::table('attendance_day_adjustments')->where('type', 'keep')->delete();
            DB::statement("ALTER TABLE attendance_day_adjustments MODIFY type ENUM('waiver','leave_debit') NOT NULL");
        }
        Schema::dropIfExists('attendance_day_requests');
        Schema::table('attendance_policies', function (Blueprint $table) {
            $table->dropColumn(['late_waiver_enabled', 'late_waiver_monthly_cap', 'short_leave_enabled', 'short_leave_minutes',
                'short_leave_monthly_count', 'auto_adjust_absent_from_leave', 'penalty_notifications', 'fix_reminder_days']);
        });
    }
};
