<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per employee per day: km travelled, first / last place and a short route, computed from
 * attendance_tracking_points, so old days keep their km and route after the raw points are archived.
 * Written only by App\Services\FieldTracking\TrackingDaySummary.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendance_tracking_daily')) {
            return;
        }
        Schema::create('attendance_tracking_daily', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->date('date'); // attendance_tracking_sessions.date
            $table->decimal('km', 9, 2)->default(0);
            $table->unsignedInteger('point_count')->default(0); // raw points of the day
            $table->dateTime('first_at');
            $table->decimal('first_lat', 10, 7)->nullable();
            $table->decimal('first_long', 10, 7)->nullable();
            $table->dateTime('last_at');
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_long', 10, 7)->nullable();
            $table->mediumText('route')->nullable(); // JSON, see TrackingDaySummary
            $table->dateTime('computed_at');

            $table->unique(['tenant_id', 'user_id', 'date'], 'atd_person_day_uq');
            $table->index(['tenant_id', 'date'], 'atd_tenant_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_tracking_daily');
    }
};
