<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Group Companies: each legal company has its own registration numbers. Run with --path. */
return new class extends Migration
{
    private const COLUMNS = ['tan_number', 'pf_number', 'esi_number', 'pt_number', 'lin_number'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('companies', $column)) {
                Schema::table('companies', fn (Blueprint $table) => $table->string($column, 50)->nullable());
            }
        }
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
