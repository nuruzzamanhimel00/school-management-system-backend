<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B6 — fees, invoices, manual payments and refunds (spec §12). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('name_bn', 100)->nullable();
            $table->string('code', 30)->unique();
            $table->string('frequency', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('fee_type_id')->constrained('fee_types')->restrictOnDelete();
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->restrictOnDelete();
            // "{class id|0}:{group id|0}" — makes the unique key work although the columns are nullable.
            $table->string('scope_key', 40);
            $table->decimal('amount', 12, 2);
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['academic_session_id', 'fee_type_id', 'scope_key'], 'fee_structures_scope_unique');
        });

        Schema::create('student_fee_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('fee_type_id')->constrained('fee_types')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'academic_session_id', 'fee_type_id'], 'student_fee_overrides_unique');
        });

        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('name_bn', 100)->nullable();
            $table->string('kind', 20);
            $table->string('calc', 10);
            $table->decimal('value', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('student_discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('discount_id')->constrained('discounts')->restrictOnDelete();
            $table->foreignId('fee_type_id')->nullable()->constrained('fee_types')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('remarks')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'academic_session_id']);
        });

        Schema::create('fine_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fee_type_id')->nullable()->constrained('fee_types')->restrictOnDelete();
            $table->string('calc', 10);
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('max_amount', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->string('billing_month', 7)->nullable();
            $table->date('issue_date');
            $table->date('due_date');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('fine_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->decimal('due_total', 12, 2);
            $table->string('status', 10)->default('unpaid');
            $table->boolean('fine_waived')->default(false);
            $table->string('cancel_reason')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status']);
            $table->index(['academic_session_id', 'billing_month']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('fee_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fee_invoice_id')->constrained('fee_invoices')->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained('fee_types')->restrictOnDelete();
            $table->string('description', 150);
            $table->decimal('amount', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('fine', 12, 2)->default(0);
            $table->decimal('net', 12, 2);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_no', 40)->unique();
            $table->string('receipt_no', 40)->nullable()->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 12, 2);
            $table->decimal('allocated_amount', 12, 2)->default(0);
            $table->decimal('advance_amount', 12, 2)->default(0);
            $table->string('method', 10);
            $table->string('transaction_ref', 100)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('status', 10)->default('pending');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejected_reason')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index('student_id');
            $table->index(['status', 'payment_date']);
            $table->index(['method', 'transaction_ref']);
        });

        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('fee_invoice_id')->constrained('fee_invoices')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['payment_id', 'fee_invoice_id']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('fee_invoice_id')->nullable()->constrained('fee_invoices')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('reason');
            $table->string('status', 10)->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejected_reason')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        foreach (['refunds', 'payment_allocations', 'payments', 'fee_invoice_items', 'fee_invoices', 'fine_rules', 'student_discounts', 'discounts', 'student_fee_overrides', 'fee_structures', 'fee_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
