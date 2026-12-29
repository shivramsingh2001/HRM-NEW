<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A department may exist without a head. Run with --path. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE departments MODIFY department_head BIGINT NULL DEFAULT NULL');
    }

    public function down(): void
    {
        DB::table('departments')->whereNull('department_head')->update(['department_head' => 0]);
        DB::statement('ALTER TABLE departments MODIFY department_head BIGINT NOT NULL');
    }
};
