<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Several attendance locations per employee. This table holds the full set;
 * `user_job_details.office_branch` stays as a copy of the primary (first)
 * location so existing single-location readers keep working. No rows = the
 * employee may use any location (same meaning as office_branch NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_attendance_locations')) {
            Schema::create('user_attendance_locations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('attendance_location_id');
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                // Restrict: removing an employee's last row would silently mean "any location".
                $table->foreign('attendance_location_id', 'ual_location_foreign')
                    ->references('id')->on('attendance_locations')->onDelete('restrict');

                $table->unique(['user_id', 'attendance_location_id'], 'ual_user_location_unique');
                $table->index(['tenant_id', 'attendance_location_id'], 'ual_tenant_location_index');
            });
        }

        // Copy today's single location as primary. Safe to re-run: employees
        // who already have rows are left alone.
        $rows = DB::table('user_job_details as j')
            ->join('users as u', 'u.id', '=', 'j.user_id')
            ->join('attendance_locations as al', 'al.id', '=', 'j.office_branch')
            ->whereNotNull('j.tenant_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('user_attendance_locations as x')->whereColumn('x.user_id', 'j.user_id'))
            ->selectRaw('j.tenant_id, j.user_id, j.office_branch, 1, NOW(), NOW()');

        DB::table('user_attendance_locations')->insertOrIgnoreUsing(
            ['tenant_id', 'user_id', 'attendance_location_id', 'is_primary', 'created_at', 'updated_at'],
            $rows
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('user_attendance_locations');
    }
};
