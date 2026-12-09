<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_routines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('period_id')->constrained('periods')->restrictOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['academic_session_id', 'section_id', 'period_id', 'day_of_week'], 'routine_section_slot');
            $table->unique(['academic_session_id', 'teacher_id', 'period_id', 'day_of_week'], 'routine_teacher_slot');
            $table->unique(['academic_session_id', 'classroom_id', 'period_id', 'day_of_week'], 'routine_room_slot');
        });

        Schema::create('routine_substitutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_routine_id')->constrained('class_routines')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('substitute_teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['class_routine_id', 'date']);
        });

        Schema::create('routine_cancellations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_routine_id')->constrained('class_routines')->cascadeOnDelete();
            $table->date('date');
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['class_routine_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_cancellations');
        Schema::dropIfExists('routine_substitutions');
        Schema::dropIfExists('class_routines');
    }
};
