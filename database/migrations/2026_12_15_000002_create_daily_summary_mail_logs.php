<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per company per summary day (per trigger) for the daily attendance
 * summary email — stops double sends, lets failed sends retry, and is the
 * send history shown to company admins and the superadmin panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('daily_summary_mail_logs')) {
            return;
        }
        Schema::create('daily_summary_mail_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->date('summary_date');                       // newest day in the email's 7-day table
            $table->string('trigger', 20)->default('schedule'); // schedule | manual | test
            $table->string('status', 20);                       // sent | partial | failed | skipped
            $table->json('recipients')->nullable();
            $table->unsignedSmallInteger('recipient_count')->default(0);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();                  // failure reason / skip reason
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'summary_date', 'trigger'], 'dsml_tenant_date_trigger_uq');
            $table->index(['status', 'summary_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_summary_mail_logs');
    }
};
