<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expense claims with several lines ("Add Expense" drawer → + Add more).
 *
 *  expense_groups            one row per claim: GRP-000123, the employee, who raised it, the fields
 *                            shared by every line (requirement type, project, description), the
 *                            number of lines and their total.
 *  expenses.expense_group_id the claim a line belongs to (NULL = a single expense, as before).
 *
 * Every line stays a normal `expenses` row with its own EXP number, so approval, payments,
 * payroll, budgets, reports and the mobile app keep working unchanged. Guarded like the other
 * Expense migrations — run on production with --path, never a bare `migrate`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('expense_groups')) {
            Schema::create('expense_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('group_number', 20)->nullable();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('created_by')->nullable(); // admin / HR who raised it (NULL = the employee)
                $table->string('requirement_type', 20);
                $table->unsignedBigInteger('project_id')->nullable();
                $table->text('description')->nullable();
                $table->unsignedSmallInteger('items_count')->default(0);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->timestamps();

                $table->unique(['tenant_id', 'group_number'], 'expense_groups_tenant_number_unique');
            });
        }

        if (Schema::hasTable('expenses') && ! Schema::hasColumn('expenses', 'expense_group_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->unsignedBigInteger('expense_group_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'expense_group_id')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->dropIndex(['expense_group_id']);
                $table->dropColumn('expense_group_id');
            });
        }
        Schema::dropIfExists('expense_groups');
    }
};
