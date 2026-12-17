<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company week-offs (Shift Settings, fixed-shift mode): which weeks of the
 * month each weekly-off day applies in, e.g. {"Saturday":[2,4]}. A day not in
 * the map (or the column NULL) = every week. tenants.default_weekoff_days
 * keeps its plain list of day names, so older readers are unaffected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (! Schema::hasColumn('tenants', 'default_weekoff_weeks')) {
                $table->json('default_weekoff_weeks')->nullable()->after('default_weekoff_days');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            if (Schema::hasColumn('tenants', 'default_weekoff_weeks')) {
                $table->dropColumn('default_weekoff_weeks');
            }
        });
    }
};
