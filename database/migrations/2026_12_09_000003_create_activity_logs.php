<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log Phase 4 — activity log: who VIEWED or EXPORTED what (pages, exports,
 * downloads, prints, mobile detail screens). High-volume, so its own table (no
 * HMAC, not in audit_logs) and auto-deleted after ACTIVITY_LOG_RETENTION_DAYS
 * (default 90) by `activity:prune`. Written by App\Http\Middleware\LogActivity
 * only when ACTIVITY_LOG_ENABLED and the company switched it on
 * (tenants.activity_log_enabled, default off). Run with --path only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('user_id')->nullable();               // who looked
                $table->unsignedBigInteger('impersonating_super_admin_id')->nullable(); // set while a Super Admin used "login as"
                $table->string('action', 20);                                    // view | export | download | print
                $table->string('route_name', 150)->nullable();
                $table->string('url', 500);
                $table->unsignedBigInteger('subject_user_id')->nullable();       // whose data (employee pages, payslips …)
                $table->string('entity_type', 100)->nullable();
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->json('filters')->nullable();                              // query string (report month, department …)
                $table->string('source', 10)->default('web');                    // web | api
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['tenant_id', 'created_at'], 'activity_logs_tenant_created_index');
                $table->index(['tenant_id', 'user_id', 'created_at'], 'activity_logs_tenant_user_index');
                $table->index(['tenant_id', 'subject_user_id', 'created_at'], 'activity_logs_tenant_subject_index');
                $table->index('created_at', 'activity_logs_created_index');       // prune
            });
        }

        if (! Schema::hasColumn('tenants', 'activity_log_enabled')) {
            Schema::table('tenants', fn (Blueprint $t) => $t->boolean('activity_log_enabled')->default(false));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        if (Schema::hasColumn('tenants', 'activity_log_enabled')) {
            Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('activity_log_enabled'));
        }
    }
};
