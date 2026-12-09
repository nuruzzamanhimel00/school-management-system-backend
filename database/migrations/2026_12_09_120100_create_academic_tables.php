<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_current')->default(false);
            $table->string('status', 20)->default('upcoming');
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('name_bn')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('name_bn')->nullable();
            $table->string('code', 20)->nullable()->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('academic_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('name_bn')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('school_classes', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('name_bn')->nullable();
            $table->unsignedTinyInteger('level')->unique();
            $table->string('stage', 20)->default('school');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('class_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('academic_group_id')->constrained('academic_groups')->restrictOnDelete();

            $table->unique(['school_class_id', 'academic_group_id']);
        });

        Schema::create('classrooms', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('room_no', 30)->nullable();
            $table->string('building')->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->restrictOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_class_id', 'shift_id', 'name']);
        });

        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('code', 30)->unique();
            $table->string('type', 30)->default('theory');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('class_subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->restrictOnDelete();
            $table->boolean('is_optional')->default(false);
            $table->decimal('full_marks', 6, 2)->nullable();
            $table->decimal('pass_marks', 6, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_class_id', 'subject_id', 'academic_group_id'], 'class_subject_unique');
        });

        Schema::create('periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->string('name', 50);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('is_break')->default(false);
            $table->timestamps();

            $table->unique(['shift_id', 'sort_order']);
        });

        Schema::create('holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->string('title');
            $table->string('title_bn')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('type', 20)->default('public');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });

        Schema::create('academic_calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->string('title');
            $table->string('title_bn')->nullable();
            $table->string('type', 20)->default('event');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });

        Schema::create('syllabi', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('nctb_reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['academic_session_id', 'school_class_id', 'subject_id', 'title'], 'syllabus_unique');
        });
    }

    public function down(): void
    {
        foreach (['syllabi', 'academic_calendar_events', 'holidays', 'periods', 'class_subjects', 'subjects', 'sections', 'classrooms', 'class_groups', 'school_classes', 'academic_groups', 'departments', 'shifts', 'academic_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
