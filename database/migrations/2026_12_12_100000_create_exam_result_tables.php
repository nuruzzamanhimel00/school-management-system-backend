<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B5 — examinations (spec §9) and results & grading (spec §10). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('name_bn', 100)->nullable();
            $table->string('code', 30)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('exam_type_id')->constrained('exam_types')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('name_bn', 150)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Not unique in the database: a soft-deleted exam must not block its name. Checked in validation.
            $table->index(['academic_session_id', 'name']);
            $table->index('status');
        });

        Schema::create('exam_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->unique(['exam_id', 'school_class_id'], 'exam_class_unique');
        });

        Schema::create('exam_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->date('exam_date')->nullable();
            $table->time('start_time')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->decimal('total_marks', 6, 2);
            $table->decimal('pass_marks', 6, 2);
            $table->decimal('written_max', 6, 2)->default(0);
            $table->decimal('mcq_max', 6, 2)->default(0);
            $table->decimal('practical_max', 6, 2)->default(0);
            $table->decimal('viva_max', 6, 2)->default(0);
            $table->decimal('assignment_max', 6, 2)->default(0);
            $table->decimal('attendance_max', 6, 2)->default(0);
            $table->timestamps();

            $table->unique(['exam_id', 'school_class_id', 'subject_id'], 'exam_subject_unique');
            $table->index('exam_date');
        });

        Schema::create('exam_seat_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedSmallInteger('seat_no');
            $table->timestamps();

            $table->unique(['exam_id', 'student_id'], 'seat_student_unique');
            $table->unique(['exam_id', 'classroom_id', 'seat_no'], 'seat_room_unique');
        });

        Schema::create('exam_invigilators', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->nullable()->constrained('exam_subjects')->nullOnDelete();
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->date('date');
            $table->timestamps();

            $table->unique(['exam_id', 'classroom_id', 'teacher_id', 'date'], 'invigilator_unique');
            $table->index(['teacher_id', 'date']);
        });

        Schema::create('exam_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('exam_subject_id')->constrained('exam_subjects')->cascadeOnDelete();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('written', 6, 2)->nullable();
            $table->decimal('mcq', 6, 2)->nullable();
            $table->decimal('practical', 6, 2)->nullable();
            $table->decimal('viva', 6, 2)->nullable();
            $table->decimal('assignment', 6, 2)->nullable();
            $table->decimal('attendance', 6, 2)->nullable();
            $table->decimal('total', 6, 2)->default(0);
            $table->boolean('is_absent')->default(false);
            $table->string('status', 20)->default('draft');
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_subject_id', 'student_enrollment_id'], 'exam_mark_unique');
            $table->index(['exam_id', 'status']);
        });

        Schema::create('grade_scales', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_default')->default(false);
            $table->decimal('optional_subject_threshold_point', 3, 2)->default(2.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('grade_ranges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grade_scale_id')->constrained('grade_scales')->cascadeOnDelete();
            $table->string('grade', 4);
            $table->decimal('min_percent', 5, 2);
            $table->decimal('max_percent', 5, 2);
            $table->decimal('grade_point', 3, 2);
            $table->string('remark', 100)->nullable();

            $table->unique(['grade_scale_id', 'grade'], 'grade_range_unique');
        });

        Schema::create('exam_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->nullOnDelete();
            $table->foreignId('grade_scale_id')->constrained('grade_scales')->restrictOnDelete();
            $table->decimal('total_marks', 8, 2)->default(0);
            $table->decimal('gpa', 3, 2)->default(0);
            $table->string('grade', 4);
            $table->string('result_status', 10);
            $table->unsignedSmallInteger('failed_subject_count')->default(0);
            $table->unsignedInteger('class_position')->nullable();
            $table->unsignedInteger('section_position')->nullable();
            $table->unsignedInteger('group_position')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['exam_id', 'student_enrollment_id'], 'exam_result_unique');
            $table->index(['exam_id', 'school_class_id', 'gpa']);
            $table->index(['student_id', 'status']);
        });

        Schema::create('exam_result_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_result_id')->constrained('exam_results')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->boolean('is_optional')->default(false);
            $table->boolean('is_absent')->default(false);
            $table->decimal('full_marks', 6, 2);
            $table->decimal('total_marks', 6, 2)->default(0);
            $table->string('grade', 4);
            $table->decimal('grade_point', 3, 2)->default(0);
            $table->boolean('is_pass')->default(false);

            $table->unique(['exam_result_id', 'subject_id'], 'exam_result_subject_unique');
        });
    }

    public function down(): void
    {
        foreach (['exam_result_subjects', 'exam_results', 'grade_ranges', 'grade_scales', 'exam_marks', 'exam_invigilators', 'exam_seat_plans', 'exam_subjects', 'exam_classes', 'exams', 'exam_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
