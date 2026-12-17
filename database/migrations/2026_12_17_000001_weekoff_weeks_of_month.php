<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A weekly (day_based) week-off can apply only in some weeks of the month,
 * e.g. Saturday in the 2nd and 4th week. JSON list of 1-5 and/or "last";
 * NULL = every week (all existing rows keep working unchanged).
 * Week n of a month = dates 7n-6 .. 7n (see App\Support\WeekOffRule).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_weekoffs', function (Blueprint $table) {
            if (! Schema::hasColumn('user_weekoffs', 'weeks_of_month')) {
                $table->json('weeks_of_month')->nullable()->after('day_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_weekoffs', function (Blueprint $table) {
            if (Schema::hasColumn('user_weekoffs', 'weeks_of_month')) {
                $table->dropColumn('weeks_of_month');
            }
        });
    }
};
