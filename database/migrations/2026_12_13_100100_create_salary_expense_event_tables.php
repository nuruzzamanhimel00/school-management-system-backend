<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B6 — expenses, teacher salary (spec §13) and school events (spec §18). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('category', 40);
            $table->decimal('amount', 12, 2);
            $table->date('expense_date');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            // Set when the row was written by the system (e.g. a salary payment); such rows are read only.
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['expense_date', 'category']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('salary_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('house_rent', 12, 2)->default(0);
            $table->decimal('medical_allowance', 12, 2)->default(0);
            $table->decimal('other_allowance', 12, 2)->default(0);
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['teacher_id', 'effective_from']);
        });

        Schema::create('salary_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->char('month', 7);
            $table->string('type', 20);
            $table->decimal('amount', 12, 2);
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['teacher_id', 'month']);
            $table->index('month');
        });

        Schema::create('salary_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->char('month', 7);
            $table->decimal('basic', 12, 2);
            $table->decimal('house_rent', 12, 2)->default(0);
            $table->decimal('medical', 12, 2)->default(0);
            $table->decimal('other_allowance', 12, 2)->default(0);
            $table->decimal('bonus', 12, 2)->default(0);
            $table->decimal('festival_bonus', 12, 2)->default(0);
            $table->decimal('deduction', 12, 2)->default(0);
            $table->decimal('gross', 12, 2);
            $table->decimal('net', 12, 2);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->string('status', 20)->default('generated');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['teacher_id', 'month']);
            $table->index(['month', 'status']);
        });

        Schema::create('salary_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('salary_sheet_id')->constrained('salary_sheets')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('payment_date');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('payment_date');
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            $table->text('description');
            $table->text('description_bn')->nullable();
            $table->string('category', 20);
            $table->dateTime('start_at');
            $table->dateTime('end_at')->nullable();
            $table->string('location', 200)->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_public')->default(false);
            $table->boolean('is_published')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('start_at');
            $table->index(['is_published', 'start_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
        Schema::dropIfExists('salary_payments');
        Schema::dropIfExists('salary_sheets');
        Schema::dropIfExists('salary_adjustments');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('expenses');
    }
};
