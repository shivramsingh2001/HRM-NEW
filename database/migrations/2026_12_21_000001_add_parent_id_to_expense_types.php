<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expense types can sit under a parent type (e.g. Travel -> Taxi). ONE level only:
 * a parent is always a top-level type (parent_id NULL) — enforced in
 * ExpenseTypeController. NULL = top-level, so every existing type is unchanged.
 * Types are never hard-deleted, but if a parent row ever goes its children
 * simply become top-level (nullOnDelete).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('expense_types') || Schema::hasColumn('expense_types', 'parent_id')) {
            return;
        }

        Schema::table('expense_types', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_id')->nullable()->after('tenant_id');
            $table->index(['tenant_id', 'parent_id'], 'expense_types_tenant_parent_idx');
            $table->foreign('parent_id', 'expense_types_parent_id_fk')
                ->references('id')->on('expense_types')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('expense_types') || ! Schema::hasColumn('expense_types', 'parent_id')) {
            return;
        }

        Schema::table('expense_types', function (Blueprint $table) {
            $table->dropForeign('expense_types_parent_id_fk');
            $table->dropIndex('expense_types_tenant_parent_idx');
            $table->dropColumn('parent_id');
        });
    }
};
