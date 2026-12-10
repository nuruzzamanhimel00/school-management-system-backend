<?php

use App\Enums\SystemRole;
use App\Models\Homework;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * routineFixture() plus: the teacher assigned to the subject in section A, a second section B of the same class
 * (not assigned) and one student with a login in each section. Time: Tuesday 2030-01-08 10:00 (UTC).
 *
 * @return array<string, mixed>
 */
function learningFixture(): array
{
    $fx = routineFixture();
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id, 'teacher_id' => $fx['teacher']->id]);
    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'shift_id' => $fx['shift']->id, 'name' => 'B']);

    return $fx + [
        'other' => $other,
        'a' => learningStudent($fx),
        'b' => learningStudent(['section' => $other] + $fx),
    ];
}

/**
 * @param  array<string, mixed>  $fx
 */
function learningStudent(array $fx): StudentEnrollment
{
    $enrollment = enrollStudent($fx);
    $enrollment->student->update(['user_id' => User::factory()->withRole(SystemRole::Student)->create()->id]);

    return $enrollment->load('student.user');
}

function actAsStudent(StudentEnrollment $enrollment): void
{
    Sanctum::actingAs($enrollment->student->user);
}

/**
 * A published lesson of the fixture's teacher, for section A unless `sections` says otherwise.
 *
 * @param  array<string, mixed>  $fx
 * @param  array<string, mixed>  $attributes
 * @param  list<int>|null  $sections
 */
function makeLesson(array $fx, array $attributes = [], ?array $sections = null): Lesson
{
    $lesson = Lesson::query()->create($attributes + [
        'academic_session_id' => $fx['session']->id, 'school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id,
        'teacher_id' => $fx['teacher']->id, 'title' => 'Lesson', 'status' => 'published',
    ]);
    $lesson->sections()->sync($sections ?? [$fx['section']->id]);

    return $lesson;
}

/**
 * Published homework for section A, due in two days, out of 10.
 *
 * @param  array<string, mixed>  $fx
 * @param  array<string, mixed>  $attributes
 */
function makeHomework(array $fx, array $attributes = []): Homework
{
    return Homework::query()->create($attributes + [
        'academic_session_id' => $fx['session']->id, 'school_class_id' => $fx['class']->id, 'section_id' => $fx['section']->id,
        'subject_id' => $fx['subject']->id, 'teacher_id' => $fx['teacher']->id, 'type' => 'homework', 'title' => 'Homework',
        'total_marks' => 10, 'due_at' => '2030-01-10 12:00:00', 'status' => 'published',
    ]);
}
