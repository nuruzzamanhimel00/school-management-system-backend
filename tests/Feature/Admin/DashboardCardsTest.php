<?php

use App\Enums\SystemRole;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\TeacherAttendance;

it('counts teachers, staff, classes, sections, teacher attendance, exams and admissions', function () {
    $fx = routineFixture();
    enrollStudent($fx, ['name' => 'Newest', 'admission_date' => now()->toDateString()]);
    TeacherAttendance::query()->create(['teacher_id' => $fx['teacher']->id, 'date' => now()->toDateString(), 'status' => 'present']);

    $type = ExamType::query()->create(['name' => 'Term', 'code' => 'TERM']);
    $exam = fn (string $name, string $start, string $end) => Exam::query()->create(['academic_session_id' => $fx['session']->id, 'exam_type_id' => $type->id, 'name' => $name, 'start_date' => $start, 'end_date' => $end, 'status' => 'draft']);
    $exam('Past', now()->subDays(20)->toDateString(), now()->subDays(10)->toDateString());
    $exam('Running', now()->subDay()->toDateString(), now()->addDay()->toDateString());
    $exam('Later', now()->addMonth()->toDateString(), now()->addMonth()->addWeek()->toDateString());

    signInAs(SystemRole::SuperAdmin);

    $this->getJson('/api/v1/admin/dashboard/summary')->assertOk()
        ->assertJsonPath('data.teachers.total', 1)
        ->assertJsonPath('data.staff.total', 2)
        ->assertJsonPath('data.classes.total', 1)
        ->assertJsonPath('data.sections.total', 1)
        ->assertJsonPath('data.teacher_attendance_today.counts.present', 1)
        ->assertJsonPath('data.teacher_attendance_today.marked', 1)
        ->assertJsonPath('data.upcoming_exams.total', 2)
        ->assertJsonPath('data.upcoming_exams.items.0.name', 'Running')
        ->assertJsonPath('data.recent_admissions.0.name', 'Newest');
});

it('leaves out the cards the user has no permission for', function () {
    signInWithPermissions(['dashboard.overview.read', 'teachers.profiles.read']);

    $data = $this->getJson('/api/v1/admin/dashboard/summary')->assertOk()->json('data');

    expect(array_keys($data))->toBe(['teachers']);
});
