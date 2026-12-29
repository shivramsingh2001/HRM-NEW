<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Slabs are matched on the full state name ("Uttar Pradesh"), which did not fit in the old column. Run with --path. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statutory_pt_slabs', fn (Blueprint $table) => $table->string('state_code', 100)->change());
    }

    public function down(): void
    {
        // Not narrowed again: longer state names would be cut off.
    }
};
