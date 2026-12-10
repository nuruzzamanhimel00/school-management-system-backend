<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('application_no', 40)->unique();
            $table->string('tracking_token')->nullable();
            $table->string('source', 10)->default('offline');
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->string('applicant_name', 150);
            $table->string('name_bn', 150)->nullable();
            $table->string('applicant_email', 190)->nullable();
            $table->date('date_of_birth');
            $table->string('gender', 10);
            $table->string('blood_group', 5)->nullable();
            $table->string('religion', 30)->nullable();
            $table->string('birth_registration_no', 30)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('father_name', 150);
            $table->string('father_phone', 30)->nullable();
            $table->string('mother_name', 150);
            $table->string('mother_phone', 30)->nullable();
            $table->string('guardian_name', 150);
            $table->string('guardian_relation', 20)->default('father');
            $table->string('guardian_phone', 30);
            $table->string('guardian_email', 190)->nullable();
            $table->string('guardian_nid', 30)->nullable();
            $table->string('guardian_occupation', 120)->nullable();
            $table->text('present_address');
            $table->text('permanent_address');
            $table->string('emergency_contact_name', 150)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->string('previous_school')->nullable();
            $table->string('previous_class', 60)->nullable();
            $table->string('previous_result', 120)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->unsignedBigInteger('student_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index(['academic_session_id', 'school_class_id']);
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('admission_no', 40)->unique();
            $table->string('student_uid', 40)->unique();
            $table->string('registration_no', 60)->nullable()->unique();
            $table->string('name', 150);
            $table->string('name_bn', 150)->nullable();
            $table->date('date_of_birth');
            $table->string('gender', 10);
            $table->string('blood_group', 5)->nullable();
            $table->string('religion', 30)->nullable();
            $table->string('birth_registration_no', 30)->nullable();
            $table->string('nationality', 60)->default('Bangladeshi');
            $table->string('photo_path')->nullable();
            $table->string('father_name', 150)->nullable();
            $table->string('father_phone', 30)->nullable();
            $table->string('mother_name', 150)->nullable();
            $table->string('mother_phone', 30)->nullable();
            $table->text('present_address');
            $table->text('permanent_address');
            $table->string('emergency_contact_name', 150);
            $table->string('emergency_contact_phone', 30);
            $table->string('previous_school')->nullable();
            $table->string('previous_class', 60)->nullable();
            $table->string('previous_result', 120)->nullable();
            $table->date('admission_date');
            $table->string('status', 20)->default('active');
            $table->foreignId('admission_application_id')->nullable()->constrained('admission_applications')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });

        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->foreign('student_id')->references('id')->on('students')->nullOnDelete();
        });

        Schema::create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->unsignedInteger('roll_no');
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('promoted_from_enrollment_id')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_session_id'], 'enrollment_student_session_unique');
            $table->unique(['academic_session_id', 'section_id', 'roll_no'], 'enrollment_roll_unique');
            $table->index(['school_class_id', 'section_id']);
        });

        Schema::create('enrollment_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_enrollment_id')->constrained('student_enrollments')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->boolean('is_optional')->default(false);
            $table->boolean('is_fourth_subject')->default(false);
            $table->timestamps();

            $table->unique(['student_enrollment_id', 'subject_id'], 'enrollment_subject_unique');
        });

        Schema::create('student_promotions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('from_enrollment_id')->constrained('student_enrollments')->cascadeOnDelete();
            $table->foreignId('to_enrollment_id')->nullable()->constrained('student_enrollments')->nullOnDelete();
            $table->string('outcome', 20)->default('promoted');
            $table->foreignId('promoted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('promoted_at');
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('student_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('type', 10);
            $table->foreignId('from_section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('to_section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->date('transfer_date');
            $table->text('reason')->nullable();
            $table->string('destination_school')->nullable();
            // Filled by the certificate module (B5).
            $table->unsignedBigInteger('certificate_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('name_bn', 150)->nullable();
            $table->string('phone', 30);
            $table->string('email', 190)->nullable();
            $table->string('nid', 30)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact', 60)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('phone');
        });

        Schema::create('guardian_student', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('relation', 20)->default('guardian');
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_receive_email')->default(true);
            $table->timestamps();

            $table->unique(['guardian_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->dropForeign(['student_id']);
        });

        foreach (['guardian_student', 'guardians', 'student_transfers', 'student_promotions', 'enrollment_subjects', 'student_enrollments', 'students', 'admission_applications'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
