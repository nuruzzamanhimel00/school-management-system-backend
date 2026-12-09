<?php

use App\Enums\SystemRole;
use App\Models\ClassRoutine;
use App\Models\Holiday;
use App\Models\Section;
use App\Models\Subject;

const SUNDAY = '2030-01-06';

/**
 * @return array{fx: array<string, mixed>, routine: ClassRoutine}
 */
function routineOnSunday(): array
{
    $fx = routineFixture();
    $routine = ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id]));

    return ['fx' => $fx, 'routine' => $routine];
}

it('assigns a substitute teacher for one date', function () {
    ['routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);
    $substitute = makeTeacher();

    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => $substitute->id, 'reason' => 'Sick'])
        ->assertCreated()->assertJsonPath('data.substitute.id', $substitute->id)->assertJsonPath('data.routine.section.name', 'A');

    $this->getJson('/api/v1/admin/routine-substitutions?filter[from]=2030-01-01&filter[to]=2030-01-31')->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/routine-substitutions?filter[teacher_id]={$substitute->id}")->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/routine-substitutions?filter[teacher_id]='.makeTeacher()->id)->assertJsonCount(0, 'data');
});

it('validates the date: weekday, session range and holidays', function () {
    ['routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);
    $payload = ['class_routine_id' => $routine->id, 'substitute_teacher_id' => makeTeacher()->id];

    $this->postJson('/api/v1/admin/routine-substitutions', $payload + ['date' => '2030-01-07'])->assertUnprocessable()->assertJsonPath('code', 'date_weekday_mismatch');
    $this->postJson('/api/v1/admin/routine-substitutions', $payload + ['date' => '2031-01-06'])->assertUnprocessable()->assertJsonPath('code', 'date_weekday_mismatch');
    $this->postJson('/api/v1/admin/routine-substitutions', $payload + ['date' => '2029-12-30'])->assertUnprocessable()->assertJsonPath('code', 'date_outside_session');

    Holiday::query()->create(['title' => 'Closed', 'start_date' => SUNDAY, 'end_date' => SUNDAY, 'type' => 'institution']);
    $this->postJson('/api/v1/admin/routine-substitutions', $payload + ['date' => SUNDAY])->assertUnprocessable()->assertJsonPath('code', 'date_on_holiday');
});

it('rejects the regular teacher, inactive teachers and busy substitutes', function () {
    ['fx' => $fx, 'routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => $fx['teacher']->id])
        ->assertUnprocessable()->assertJsonPath('code', 'substitute_same_teacher');

    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => makeTeacher(['employment_status' => 'resigned'])->id])
        ->assertUnprocessable();

    // A teacher who already teaches at that time on that weekday is busy …
    $busy = makeTeacher();
    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);
    ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id, 'section_id' => $other->id, 'teacher_id' => $busy->id]));

    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => $busy->id])
        ->assertConflict()->assertJsonPath('code', 'substitute_busy');
});

it('frees a substitute whose own class is cancelled that day', function () {
    ['fx' => $fx, 'routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);
    $busy = makeTeacher();
    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);
    $theirs = ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id, 'section_id' => $other->id, 'teacher_id' => $busy->id]));

    $this->postJson('/api/v1/admin/routine-cancellations', ['class_routine_id' => $theirs->id, 'date' => SUNDAY, 'reason' => 'Trip'])->assertCreated();
    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => $busy->id])->assertCreated();
});

it('does not allow one class to be both substituted and cancelled on a date', function () {
    ['routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => makeTeacher()->id])->assertCreated();
    $this->postJson('/api/v1/admin/routine-cancellations', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'reason' => 'Rain'])->assertConflict()->assertJsonPath('code', 'routine_changed_already');
    $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => makeTeacher()->id])->assertConflict();
});

it('cancels a class, lists and removes the cancellation, and has no update verb', function () {
    ['routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/routine-cancellations', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'reason' => 'Teacher training'])
        ->assertCreated()->assertJsonPath('data.reason', 'Teacher training')->json('data.id');

    $this->postJson('/api/v1/admin/routine-cancellations', ['class_routine_id' => $routine->id, 'date' => SUNDAY])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->getJson('/api/v1/admin/routine-cancellations?filter[section_id]='.$routine->section_id)->assertJsonCount(1, 'data');
    $this->putJson("/api/v1/admin/routine-cancellations/$id", ['reason' => 'x'])->assertStatus(405);
    $this->deleteJson("/api/v1/admin/routine-cancellations/$id")->assertNoContent();
});

it('updates a substitution to another teacher', function () {
    ['routine' => $routine] = routineOnSunday();
    signInAs(SystemRole::Admin);
    $first = makeTeacher();
    $second = makeTeacher();

    $id = $this->postJson('/api/v1/admin/routine-substitutions', ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => $first->id])->json('data.id');
    $this->putJson("/api/v1/admin/routine-substitutions/$id", ['class_routine_id' => $routine->id, 'date' => SUNDAY, 'substitute_teacher_id' => $second->id])
        ->assertOk()->assertJsonPath('data.substitute.id', $second->id);
});

it('blocks removing a subject-teacher link with routines? (subjects used in a routine cannot be deleted)', function () {
    ['fx' => $fx] = routineOnSunday();
    signInAs(SystemRole::Admin);

    $this->deleteJson("/api/v1/admin/subjects/{$fx['subject']->id}")->assertConflict()->assertJsonPath('code', 'in_use');
    expect(Subject::query()->find($fx['subject']->id))->not->toBeNull();
});
