<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Group Companies: moves of an employee between companies, first hire date, and the companies an HR user is limited to. Run with --path. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_company_transfers')) {
            Schema::create('employee_company_transfers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('from_company_id');
                $table->unsignedBigInteger('to_company_id');
                $table->date('effective_date');
                $table->string('reason', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['tenant_id', 'user_id', 'effective_date'], 'ect_person_date');
            });
        }
        if (! Schema::hasTable('hr_company_access')) {
            Schema::create('hr_company_access', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('company_id');
                $table->timestamps();
                $table->unique(['user_id', 'company_id']);
                $table->index('tenant_id');
            });
        }
        if (! Schema::hasColumn('user_job_details', 'first_hire_date')) {
            Schema::table('user_job_details', fn (Blueprint $table) => $table->date('first_hire_date')->nullable()->after('joining_date'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_company_transfers');
        Schema::dropIfExists('hr_company_access');
        Schema::table('user_job_details', fn (Blueprint $table) => $table->dropColumn('first_hire_date'));
    }
};
