<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance access (Finance module plan, Phase 2): who in the company works in
 * Finance, on top of their normal Employee / Manager role. One row per user;
 * access is switched off with `status`, rows are never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('finance_members')) {
            return;
        }

        Schema::create('finance_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('level', 20)->default('employee'); // manager | employee
            $table->unsignedBigInteger('finance_manager_id')->nullable(); // users.id; null = reports to every finance manager
            $table->boolean('can_view_salary')->default(false);
            $table->boolean('can_settle')->default(false);
            $table->boolean('can_export')->default(false);
            $table->string('status', 20)->default('active'); // active | inactive
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('finance_manager_id')->references('id')->on('users')->onDelete('set null');

            $table->unique('user_id', 'finance_members_user_unique');
            $table->index(['tenant_id', 'status', 'level'], 'finance_members_tenant_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_members');
    }
};
