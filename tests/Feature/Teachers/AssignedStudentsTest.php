<?php

use App\Enums\EnrollmentStatus;
use App\Models\ClassTeacherAssignment;
use App\Models\Section;
use App\Models\TeacherSubjectAssignment;

it('lists only the students of the sections the teacher is responsible for', function () {
    $fx = routineFixture();
    $teacher = actingAsTeacher();
    $b = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);
    $c = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'C']);

    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $teacher->id]);
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $b->id, 'subject_id' => $fx['subject']->id, 'teacher_id' => $teacher->id]);

    enrollStudent($fx, ['name' => 'Alpha', 'father_name' => 'Secret Father', 'student_uid' => 'STD-000001'], 1);
    enrollStudent(['session' => $fx['session'], 'section' => $b], ['name' => 'Beta', 'student_uid' => 'STD-000002'], 77);
    enrollStudent(['session' => $fx['session'], 'section' => $c], ['name' => 'Gamma', 'student_uid' => 'STD-000003'], 3);
    enrollStudent($fx, ['name' => 'Left'], 9)->update(['status' => EnrollmentStatus::Transferred]);
    enrollStudent($fx, ['name' => 'Deleted'], 11)->student->delete();

    $list = $this->getJson('/api/v1/teacher/students')->assertOk()->assertJsonPath('meta.total', 2);

    expect(collect($list->json('data'))->pluck('name')->all())->toBe(['Alpha', 'Beta'])
        ->and(array_keys($list->json('data.0')))->toBe(['id', 'name', 'name_bn', 'student_uid', 'roll_no', 'class', 'section', 'photo_url']);

    $this->getJson("/api/v1/teacher/students?section_id={$b->id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Beta');
    $this->getJson('/api/v1/teacher/students?search=alp')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/teacher/students?search=77')->assertOk()->assertJsonPath('data.0.name', 'Beta');
    $this->getJson('/api/v1/teacher/students?search=Gamma')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/teacher/students?section_id={$c->id}")->assertForbidden()->assertJsonPath('code', 'not_your_section');
});

it('shows nothing to a teacher without assignments', function () {
    $fx = routineFixture();
    enrollStudent($fx);
    actingAsTeacher();

    $this->getJson('/api/v1/teacher/students')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/teacher/students?section_id={$fx['section']->id}")->assertForbidden();
});
