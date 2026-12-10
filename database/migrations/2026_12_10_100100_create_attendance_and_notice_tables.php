<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->date('date');
            // "daily" or "subject:{id}": lets one student have a daily row and one row per subject on the same date.
            $table->string('scope_key', 24)->default('daily');
            $table->string('status', 12);
            $table->string('remarks')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_enrollment_id', 'date', 'scope_key'], 'student_attendance_unique');
            $table->index(['section_id', 'date']);
            $table->index(['date', 'status']);
        });

        Schema::create('student_attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_attendance_id')->constrained('student_attendances')->cascadeOnDelete();
            $table->string('old_status', 12);
            $table->string('new_status', 12);
            $table->string('reason');
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('teacher_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 12);
            $table->time('check_in_at')->nullable();
            $table->time('check_out_at')->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_leave_minutes')->default(0);
            $table->string('remarks')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'date']);
            $table->index(['date', 'status']);
        });

        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->string('title_bn', 200)->nullable();
            $table->text('body');
            $table->text('body_bn')->nullable();
            $table->string('type', 20)->default('general');
            $table->string('audience', 20)->default('all');
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->boolean('is_public')->default(false);
            $table->boolean('send_email')->default(false);
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('email_queued_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_published', 'publish_at']);
            $table->index('audience');
        });

        Schema::create('email_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 40);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_email', 190);
            $table->string('recipient_name', 150)->nullable();
            $table->string('locale', 5)->default('en');
            $table->string('subject')->nullable();
            $table->string('related_type', 60)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 10)->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('queued_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['related_type', 'related_id']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['email_logs', 'notices', 'teacher_attendances', 'student_attendance_corrections', 'student_attendances'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
