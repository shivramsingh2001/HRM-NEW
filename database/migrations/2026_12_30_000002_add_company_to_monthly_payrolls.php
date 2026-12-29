<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Group Companies: the company a payslip was made for, with its details as they were that day. Run with --path. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_payrolls', function (Blueprint $table) {
            if (! Schema::hasColumn('monthly_payrolls', 'company_id')) {
                $table->unsignedBigInteger('company_id')->nullable();
                $table->index(['tenant_id', 'company_id'], 'monthly_payrolls_company_index');
            }
            if (! Schema::hasColumn('monthly_payrolls', 'company_details')) {
                $table->json('company_details')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('monthly_payrolls', function (Blueprint $table) {
            $table->dropIndex('monthly_payrolls_company_index');
            $table->dropColumn(['company_id', 'company_details']);
        });
    }
};
