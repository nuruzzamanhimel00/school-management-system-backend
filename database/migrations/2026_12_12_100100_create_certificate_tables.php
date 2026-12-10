<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B5 — certificates and their templates (spec §17). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 30);
            $table->string('name', 150);
            $table->string('title', 150);
            $table->string('title_bn', 150)->nullable();
            // Plain text with {{placeholders}}; never HTML.
            $table->text('body');
            $table->text('body_bn')->nullable();
            $table->string('signatory_title', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        Schema::create('certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('certificate_template_id')->constrained('certificate_templates')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('certificate_no', 60)->unique();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->date('issued_date');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            // Snapshot of the template text and placeholder values at the time of issue.
            $table->json('data');
            $table->string('status', 20)->default('issued');
            $table->string('revoked_reason')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('certificate_templates');
    }
};
