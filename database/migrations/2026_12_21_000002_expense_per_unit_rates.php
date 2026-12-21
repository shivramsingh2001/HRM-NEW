<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-unit expense pricing (e.g. Travel › Car at ₹12 per km).
 *
 * expense_types
 *   claim_mode     'amount'   = the employee types the amount (default; every existing type)
 *                  'per_unit' = the employee enters a quantity (km); amount = quantity × rate_per_unit
 *   unit_label     what is counted, e.g. "km" (NULL for 'amount')
 *   rate_per_unit  ₹ per unit (NULL for 'amount')
 *
 * expenses — a snapshot of how a per-unit claim was priced, so changing the type's
 * rate later never changes an old claim. All NULL for a typed-amount claim.
 *   quantity, unit_label, unit_rate
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_types', function (Blueprint $table) {
            if (! Schema::hasColumn('expense_types', 'claim_mode')) {
                $table->string('claim_mode', 20)->default('amount')->after('description');
            }
            if (! Schema::hasColumn('expense_types', 'unit_label')) {
                $table->string('unit_label', 20)->nullable()->after('claim_mode');
            }
            if (! Schema::hasColumn('expense_types', 'rate_per_unit')) {
                $table->decimal('rate_per_unit', 15, 2)->nullable()->after('unit_label');
            }
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (! Schema::hasColumn('expenses', 'quantity')) {
                $table->decimal('quantity', 12, 2)->nullable()->after('amount');
            }
            if (! Schema::hasColumn('expenses', 'unit_label')) {
                $table->string('unit_label', 20)->nullable()->after('quantity');
            }
            if (! Schema::hasColumn('expenses', 'unit_rate')) {
                $table->decimal('unit_rate', 15, 2)->nullable()->after('unit_label');
            }
        });
    }

    public function down(): void
    {
        foreach (['expenses' => ['unit_rate', 'unit_label', 'quantity'], 'expense_types' => ['rate_per_unit', 'unit_label', 'claim_mode']] as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
    }
};
