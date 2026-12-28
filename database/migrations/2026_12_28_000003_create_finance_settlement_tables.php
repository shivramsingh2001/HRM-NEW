<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance module plan, Phase 3 — salary check and payment.
 *  - finance_reviews: one row per payslip (later: per expense) in Finance.
 *  - finance_events: append-only history of every step.
 *  - salary_settlements / _items: the payment voucher and its lines. A line is
 *    never deleted; reversing it clears active_payroll_id, whose unique index
 *    is what stops a payslip from being paid twice.
 *  - finance_voucher_sequences: running voucher number per company.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finance_reviews')) {
            Schema::create('finance_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('subject_type', 20); // salary | expense
                $table->unsignedBigInteger('subject_id'); // monthly_payrolls.id / expenses.id
                $table->unsignedBigInteger('user_id'); // the employee being paid
                $table->char('period', 7);
                $table->decimal('amount', 15, 2);
                $table->string('status', 20)->default('in_review'); // in_review | on_hold | ready | settled | returned
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->string('hold_reason', 500)->nullable();
                $table->timestamps();

                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
                $table->unique(['subject_type', 'subject_id'], 'finance_reviews_subject_unique');
                $table->index(['tenant_id', 'subject_type', 'status', 'period'], 'finance_reviews_queue_index');
                $table->index('assigned_to', 'finance_reviews_assigned_index');
            });
        }

        if (! Schema::hasTable('finance_events')) {
            Schema::create('finance_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('finance_review_id');
                $table->string('action', 30);
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20)->nullable();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
                $table->index(['finance_review_id', 'id'], 'finance_events_review_index');
            });
        }

        if (! Schema::hasTable('finance_voucher_sequences')) {
            Schema::create('finance_voucher_sequences', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->primary();
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('salary_settlements')) {
            Schema::create('salary_settlements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('voucher_number', 30);
                $table->date('payment_date');
                $table->string('payment_mode', 50);
                $table->string('transaction_reference', 100)->nullable();
                $table->string('remarks', 500)->nullable();
                $table->string('proof_path')->nullable();
                $table->string('proof_name')->nullable();
                $table->decimal('total_amount', 15, 2);
                $table->unsignedInteger('line_count');
                $table->string('idempotency_key', 64);
                $table->unsignedBigInteger('settled_by');
                $table->timestamps();

                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
                $table->unique(['tenant_id', 'voucher_number'], 'salary_settlements_voucher_unique');
                $table->unique(['tenant_id', 'idempotency_key'], 'salary_settlements_idempotency_unique');
                $table->index(['tenant_id', 'payment_date'], 'salary_settlements_date_index');
            });
        }

        if (! Schema::hasTable('salary_settlement_items')) {
            Schema::create('salary_settlement_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('salary_settlement_id');
                $table->unsignedBigInteger('finance_review_id');
                $table->unsignedBigInteger('monthly_payroll_id');
                $table->unsignedBigInteger('active_payroll_id')->nullable(); // = monthly_payroll_id until reversed
                $table->unsignedBigInteger('user_id');
                $table->char('payroll_month', 7);
                $table->decimal('amount', 15, 2);
                $table->string('transaction_reference', 100)->nullable();
                $table->unsignedBigInteger('reversed_by')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->string('reversal_reason', 500)->nullable();
                $table->timestamps();

                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
                $table->foreign('salary_settlement_id')->references('id')->on('salary_settlements')->onDelete('cascade');
                $table->unique('active_payroll_id', 'salary_settlement_items_active_unique');
                $table->index('monthly_payroll_id', 'salary_settlement_items_payroll_index');
            });
        }
    }

    public function down(): void
    {
        foreach (['salary_settlement_items', 'salary_settlements', 'finance_voucher_sequences', 'finance_events', 'finance_reviews'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
