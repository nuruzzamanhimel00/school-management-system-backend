<?php

use App\Enums\SystemRole;
use App\Models\Classroom;
use App\Models\ClassRoutine;
use App\Models\Period;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Subject;

it('requires routine permissions', function () {
    signInAs(SystemRole::Accountant);

    $this->getJson('/api/v1/admin/routines')->assertForbidden();
    $this->postJson('/api/v1/admin/routines', [])->assertForbidden();
});

it('creates a routine entry in the current session and returns the weekly grid', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/routines', routinePayload($fx))
        ->assertCreated()
        ->assertJsonPath('data.academic_session_id', $fx['session']->id)
        ->assertJsonPath('data.day', 'sunday')
        ->assertJsonPath('data.period.start_time', '08:00')
        ->assertJsonPath('data.teacher.employee_id', $fx['teacher']->employee_id);

    $this->getJson("/api/v1/admin/routines?section_id={$fx['section']->id}")->assertOk()
        ->assertJsonPath('data.session.name', '2030')
        ->assertJsonCount(7, 'data.days')
        ->assertJsonCount(2, 'data.periods')
        ->assertJsonCount(1, 'data.entries')
        ->assertJsonPath('data.days.0.key', 'saturday');

    $this->getJson("/api/v1/admin/routines?teacher_id={$fx['teacher']->id}")->assertJsonCount(1, 'data.entries');
    $this->getJson('/api/v1/admin/routines?teacher_id='.makeTeacher()->id)->assertJsonCount(0, 'data.entries');
});

it('answers 409 no_current_session when none exists', function () {
    signInAs(SystemRole::Admin);

    $this->getJson('/api/v1/admin/routines')->assertConflict()->assertJsonPath('code', 'no_current_session');
});

it('detects a section clash', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx))->assertCreated();

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['teacher_id' => makeTeacher()->id]))
        ->assertConflict()->assertJsonPath('code', 'routine_conflict')->assertJsonPath('conflicts.0.code', 'section_busy');
});

it('detects a teacher clash across sections in the same period', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx))->assertCreated();

    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['section_id' => $other->id]))
        ->assertConflict()->assertJsonPath('conflicts.0.code', 'teacher_busy');

    // The same teacher is fine in the next period, or on another day.
    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['section_id' => $other->id, 'period_id' => $fx['p2']->id]))->assertCreated();
    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['section_id' => $other->id, 'day_of_week' => 2]))->assertCreated();
});

it('detects a teacher clash between overlapping periods of different shifts', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx))->assertCreated();

    $day = Shift::factory()->create(['name' => 'Day']);
    $overlapping = Period::factory()->create(['shift_id' => $day->id, 'sort_order' => 1, 'start_time' => '08:30:00', 'end_time' => '09:10:00']);
    $later = Period::factory()->create(['shift_id' => $day->id, 'sort_order' => 2, 'start_time' => '09:30:00', 'end_time' => '10:10:00']);
    $daySection = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $day->id, 'name' => 'D']);

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['section_id' => $daySection->id, 'period_id' => $overlapping->id]))
        ->assertConflict()->assertJsonPath('conflicts.0.code', 'teacher_busy');

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['section_id' => $daySection->id, 'period_id' => $later->id]))->assertCreated();
});

it('detects a classroom clash', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $room = Classroom::factory()->create();
    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['classroom_id' => $room->id]))->assertCreated();

    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['section_id' => $other->id, 'teacher_id' => makeTeacher()->id, 'classroom_id' => $room->id]))
        ->assertConflict()->assertJsonPath('conflicts.0.code', 'classroom_busy');
});

it('rejects breaks, wrong-shift periods, subjects outside the class and inactive teachers', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $break = Period::factory()->create(['shift_id' => $fx['shift']->id, 'sort_order' => 3, 'start_time' => '09:20:00', 'end_time' => '09:50:00', 'is_break' => true]);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['period_id' => $break->id]))->assertConflict()->assertJsonPath('conflicts.0.code', 'period_is_break');

    $otherShiftPeriod = Period::factory()->create(['shift_id' => Shift::factory()->create()->id, 'sort_order' => 1]);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['period_id' => $otherShiftPeriod->id]))->assertConflict()->assertJsonPath('conflicts.0.code', 'period_shift_mismatch');

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['subject_id' => Subject::factory()->create()->id]))->assertConflict()->assertJsonPath('conflicts.0.code', 'subject_not_in_class');

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['teacher_id' => makeTeacher(['employment_status' => 'resigned'])->id]))->assertConflict()->assertJsonPath('conflicts.0.code', 'teacher_not_active');
});

it('reports every conflict at once and offers a dry run', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/routines', routinePayload($fx))->assertCreated();

    $response = $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['subject_id' => Subject::factory()->create()->id]))->assertConflict();
    expect(collect($response->json('conflicts'))->pluck('code')->all())->toContain('subject_not_in_class', 'section_busy', 'teacher_busy');

    $this->postJson('/api/v1/admin/routines/check-conflicts', routinePayload($fx))->assertOk()->assertJsonCount(2, 'data.conflicts');
    $this->postJson('/api/v1/admin/routines/check-conflicts', routinePayload($fx, ['day_of_week' => 3]))->assertOk()->assertJsonCount(0, 'data.conflicts');
    expect(ClassRoutine::query()->count())->toBe(1);
});

it('updates an entry without conflicting with itself and deletes it', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/routines', routinePayload($fx))->assertCreated()->json('data.id');

    $this->putJson("/api/v1/admin/routines/$id", routinePayload($fx, ['classroom_id' => Classroom::factory()->create()->id]))->assertOk();

    $other = routinePayload($fx, ['period_id' => $fx['p2']->id]);
    $second = $this->postJson('/api/v1/admin/routines', $other)->assertCreated()->json('data.id');
    $this->putJson("/api/v1/admin/routines/$second", routinePayload($fx))->assertConflict()->assertJsonPath('conflicts.0.code', 'section_busy');

    $this->deleteJson("/api/v1/admin/routines/$id")->assertNoContent();
    expect(ClassRoutine::query()->count())->toBe(1);
});

it('validates routine input', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/routines', routinePayload($fx, ['day_of_week' => 9, 'teacher_id' => 99999]))
        ->assertUnprocessable()->assertJsonValidationErrors(['day_of_week', 'teacher_id']);
});
