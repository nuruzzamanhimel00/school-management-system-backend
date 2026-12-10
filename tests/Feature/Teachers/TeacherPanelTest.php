<?php

use App\Enums\SystemRole;
use App\Models\ClassRoutine;
use App\Models\ClassTeacherAssignment;
use App\Models\Holiday;
use App\Models\RoutineCancellation;
use App\Models\RoutineSubstitution;
use App\Models\Section;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('keeps the teacher panel for teachers with a profile', function () {
    signInAs(SystemRole::Admin);
    $this->getJson('/api/v1/teacher/profile')->assertForbidden()->assertJsonPath('code', 'wrong_panel');

    signInAs(SystemRole::Teacher); // role but no teacher profile
    $this->getJson('/api/v1/teacher/profile')->assertForbidden()->assertJsonPath('code', 'teacher_profile_missing');

    $this->getJson('/api/v1/teacher/dashboard')->assertForbidden();
});

it('shows and edits only the allowed own profile fields', function () {
    Storage::fake('public');
    $teacher = actingAsTeacher(['designation' => 'Head Teacher', 'employee_id' => 'T-77']);

    $this->getJson('/api/v1/teacher/profile')->assertOk()->assertJsonPath('data.employee_id', 'T-77');

    $this->putJson('/api/v1/teacher/profile', ['present_address' => 'Dhaka', 'phone' => '01987654321', 'designation' => 'Principal', 'employee_id' => 'HACK'])
        ->assertOk()->assertJsonPath('data.present_address', 'Dhaka')->assertJsonPath('data.designation', 'Head Teacher')->assertJsonPath('data.employee_id', 'T-77');

    expect($teacher->user->fresh()->phone)->toBe('01987654321');

    $this->post('/api/v1/teacher/profile', ['photo' => UploadedFile::fake()->image('p.png', 100, 100)], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertExists($teacher->fresh()->image()->getPathRelativeToRoot());

    $other = makeTeacher(['phone' => '01555555555']);
    $other->user->update(['phone' => '01555555555']);
    $this->putJson('/api/v1/teacher/profile', ['phone' => '01555555555'])->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('lists assigned sections and subjects for the current session', function () {
    $fx = routineFixture();
    $teacher = actingAsTeacher();
    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);

    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $teacher->id]);
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id, 'teacher_id' => $teacher->id]);
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $other->id, 'subject_id' => $fx['subject']->id, 'teacher_id' => $teacher->id]);
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => Section::factory()->create()->id, 'teacher_id' => makeTeacher()->id]);

    $response = $this->getJson('/api/v1/teacher/assignments')->assertOk()->assertJsonCount(2, 'data.sections');
    $sections = collect($response->json('data.sections'));

    expect($sections->firstWhere('section.id', $fx['section']->id)['is_class_teacher'])->toBeTrue()
        ->and($sections->firstWhere('section.id', $other->id)['is_class_teacher'])->toBeFalse()
        ->and($sections->firstWhere('section.id', $other->id)['subjects'][0]['id'])->toBe($fx['subject']->id);
});

it('returns an empty assignment list when there is no current session', function () {
    actingAsTeacher();

    $this->getJson('/api/v1/teacher/assignments')->assertOk()->assertJsonPath('data.sections', []);
});

it('builds the weekly routine with cancelled, handed-over and covered classes', function () {
    $fx = routineFixture();
    $teacher = $fx['teacher'];
    Sanctum::actingAs($teacher->user);

    $sunday = ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id]));
    $monday = ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id, 'day_of_week' => 2]));
    $tuesday = ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id, 'day_of_week' => 3]));

    RoutineCancellation::query()->create(['class_routine_id' => $sunday->id, 'date' => '2030-01-06', 'reason' => 'Rain']);
    $replacement = makeTeacher();
    RoutineSubstitution::query()->create(['class_routine_id' => $monday->id, 'date' => '2030-01-07', 'substitute_teacher_id' => $replacement->id]);

    // This teacher also covers a colleague's class on Wednesday 2030-01-09 (period 2).
    $colleague = makeTeacher();
    $section2 = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);
    $wednesday = ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id, 'section_id' => $section2->id, 'teacher_id' => $colleague->id, 'day_of_week' => 4, 'period_id' => $fx['p2']->id]));
    RoutineSubstitution::query()->create(['class_routine_id' => $wednesday->id, 'date' => '2030-01-09', 'substitute_teacher_id' => $teacher->id]);

    $response = $this->getJson('/api/v1/teacher/routine?date=2030-01-08')->assertOk()
        ->assertJsonPath('data.week_start', '2030-01-05')->assertJsonPath('data.week_end', '2030-01-11');

    $byDate = collect($response->json('data.items'))->keyBy('date');

    expect($byDate['2030-01-06']['status'])->toBe('cancelled')->and($byDate['2030-01-06']['note'])->toBe('Rain')
        ->and($byDate['2030-01-07']['status'])->toBe('substituted_out')->and($byDate['2030-01-07']['substitute']['id'])->toBe($replacement->id)
        ->and($byDate['2030-01-08']['status'])->toBe('regular')
        ->and($byDate['2030-01-09']['status'])->toBe('substituting')
        ->and($response->json('data.items'))->toHaveCount(4);

    // The previous week has none of these changes.
    // Weeks before the session starts have no classes; a holiday marks the class as not held.
    $this->getJson('/api/v1/teacher/routine?date=2029-12-20')->assertJsonCount(0, 'data.items');

    Holiday::query()->create(['title' => 'Closed', 'start_date' => '2030-01-08', 'end_date' => '2030-01-08', 'type' => 'institution']);
    $holiday = collect($this->getJson('/api/v1/teacher/routine?date=2030-01-08')->json('data.items'))->keyBy('date');
    expect($holiday['2030-01-08']['status'])->toBe('holiday');
    $this->getJson('/api/v1/teacher/routine?date=bad')->assertUnprocessable();
});

it('shows the teacher dashboard summary', function () {
    $fx = routineFixture();
    Sanctum::actingAs($fx['teacher']->user);
    ClassRoutine::query()->create(routinePayload($fx, ['academic_session_id' => $fx['session']->id]));
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id, 'teacher_id' => $fx['teacher']->id]);

    $this->getJson('/api/v1/teacher/dashboard')->assertOk()
        ->assertJsonPath('data.teacher.employee_id', $fx['teacher']->employee_id)
        ->assertJsonPath('data.session.name', '2030')
        ->assertJsonPath('data.counts.sections', 1)
        ->assertJsonPath('data.counts.subjects', 1)
        ->assertJsonPath('data.counts.pending_leaves', 0)
        ->assertJsonStructure(['data' => ['today']]);
});
