<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('employee_id', 40)->unique();
            $table->string('name_bn')->nullable();
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->default('male');
            $table->string('blood_group', 5)->nullable();
            $table->string('religion', 30)->nullable();
            $table->string('phone', 30);
            $table->string('nid', 30)->nullable();
            $table->text('present_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('photo_path')->nullable();
            $table->date('joining_date');
            $table->string('designation');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('teacher_type', 20)->default('full_time');
            $table->string('employment_status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('teacher_qualifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('degree');
            $table->string('institution');
            $table->string('board_or_university')->nullable();
            $table->unsignedSmallInteger('passing_year')->nullable();
            $table->string('result', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('teacher_experiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('organization');
            $table->string('designation');
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('applicant_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('applicant_role', 20);
            $table->unsignedBigInteger('student_id')->nullable();
            $table->string('leave_type', 30);
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedSmallInteger('days');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('class_teacher_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['academic_session_id', 'section_id'], 'class_teacher_unique');
        });

        Schema::create('teacher_subject_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['academic_session_id', 'section_id', 'subject_id'], 'teacher_subject_unique');
        });
    }

    public function down(): void
    {
        foreach (['teacher_subject_assignments', 'class_teacher_assignments', 'leave_applications', 'teacher_experiences', 'teacher_qualifications', 'teachers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
