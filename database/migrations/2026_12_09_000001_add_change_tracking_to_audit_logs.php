<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log Phase 1 — lets audit_logs hold field-level change history.
 *
 *  - subject_user_id: the employee the change is about (Employee 360 history, "who changed X's data")
 *  - batch_id:        one id per request / command, so one "Save" that touches several tables groups together
 *  - source:          web | api | console | import
 *
 * The HMAC canonical string (AuditLogger / superadmin AuditVerify) does not include these
 * columns, so existing signatures stay valid. Run with --path only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'subject_user_id')) {
                $table->unsignedBigInteger('subject_user_id')->nullable()->after('entity_id');
            }
            if (! Schema::hasColumn('audit_logs', 'batch_id')) {
                $table->char('batch_id', 36)->nullable()->after('subject_user_id');
            }
            if (! Schema::hasColumn('audit_logs', 'source')) {
                $table->string('source', 20)->nullable()->after('batch_id');
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['tenant_id', 'subject_user_id', 'created_at'], 'audit_logs_tenant_subject_created_index');
            $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_index');
            $table->index('batch_id', 'audit_logs_batch_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_tenant_subject_created_index');
            $table->dropIndex('audit_logs_entity_index');
            $table->dropIndex('audit_logs_batch_index');
            $table->dropColumn(['subject_user_id', 'batch_id', 'source']);
        });
    }
};
