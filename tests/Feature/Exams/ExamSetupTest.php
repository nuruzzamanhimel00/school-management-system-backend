<?php

use App\Enums\SystemRole;
use App\Models\Classroom;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Subject;
use Database\Seeders\ExamSeeder;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    $this->seed(ExamSeeder::class);
});

it('creates an exam with classes and moves between draft and scheduled', function () {
    $fx = examFixture(withPapers: false);
    signInAs(SystemRole::Admin);

    $response = $this->postJson('/api/v1/admin/exams', [
        'academic_session_id' => $fx['session']->id,
        'exam_type_id' => $fx['exam']->exam_type_id,
        'name' => 'Model test',
        'start_date' => '2030-04-01',
        'end_date' => '2030-04-10',
        'class_ids' => [$fx['class']->id],
    ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.classes.0.id', $fx['class']->id);

    $id = $response->json('data.id');

    $this->postJson("/api/v1/admin/exams/$id/status", ['status' => 'scheduled'])->assertStatus(422)->assertJsonPath('code', 'exam_no_subjects');
    $this->postJson('/api/v1/admin/exams', ['academic_session_id' => $fx['session']->id, 'exam_type_id' => $fx['exam']->exam_type_id, 'name' => 'Model test', 'start_date' => '2030-04-01', 'end_date' => '2030-04-02', 'class_ids' => [$fx['class']->id]])
        ->assertStatus(422)->assertJsonValidationErrors('name');
    $this->getJson('/api/v1/admin/exams?filter[status]=draft')->assertOk()->assertJsonPath('meta.total', 2);
    $this->deleteJson("/api/v1/admin/exams/$id")->assertNoContent();
});

it('protects exam types in use', function () {
    $fx = examFixture(withPapers: false);
    signInAs(SystemRole::Admin);

    $this->getJson('/api/v1/admin/exam-types')->assertOk()->assertJsonPath('meta.total', 10);
    $this->deleteJson("/api/v1/admin/exam-types/{$fx['exam']->exam_type_id}")->assertStatus(409)->assertJsonPath('code', 'in_use');
    $this->postJson('/api/v1/admin/exam-types', ['name' => 'Surprise test', 'code' => 'ST'])->assertCreated();
});

it('suggests papers and validates the mark distribution', function () {
    $fx = examFixture(withPapers: false);
    signInAs(SystemRole::Admin);
    $url = "/api/v1/admin/exams/{$fx['exam']->id}/subjects";

    $this->getJson("$url/defaults?school_class_id={$fx['class']->id}")->assertOk()
        ->assertJsonPath('data.0.total_marks', '100.00')->assertJsonPath('data.0.pass_marks', '33.00')->assertJsonCount(2, 'data');

    $row = ['subject_id' => $fx['subject']->id, 'total_marks' => 100, 'pass_marks' => 33, 'written_max' => 70, 'mcq_max' => 20];
    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => [$row]])
        ->assertStatus(422)->assertJsonValidationErrors('subjects.0.total_marks');
    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => [['subject_id' => $fx['subject']->id, 'total_marks' => 50, 'pass_marks' => 60]]])
        ->assertStatus(422)->assertJsonValidationErrors('subjects.0.pass_marks');

    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => [['subject_id' => $fx['subject']->id, 'total_marks' => 50, 'pass_marks' => 17]]])
        ->assertOk()->assertJsonPath('data.0.written_max', '50.00')->assertJsonPath('data.0.mcq_max', '0.00');
});

it('rejects overlapping papers and rooms', function () {
    $fx = examFixture(withPapers: false);
    signInAs(SystemRole::Admin);
    $room = Classroom::factory()->create();
    $url = "/api/v1/admin/exams/{$fx['exam']->id}/subjects";
    $paper = fn (Subject $subject, string $time): array => [
        'subject_id' => $subject->id, 'total_marks' => 100, 'pass_marks' => 33,
        'exam_date' => '2030-03-02', 'start_time' => $time, 'duration_minutes' => 180, 'classroom_id' => $room->id,
    ];

    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => [$paper($fx['subject'], '10:00'), $paper($fx['english'], '12:00')]])
        ->assertStatus(422)->assertJsonPath('code', 'exam_time_clash');
    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => [$paper($fx['subject'], '10:00')]])->assertOk()
        ->assertJsonPath('data.0.start_time', '10:00')->assertJsonPath('data.0.classroom.id', $room->id);

    $other = examFixtureExtraExam($fx);
    $otherUrl = "/api/v1/admin/exams/{$other->id}/subjects";
    $this->putJson($otherUrl, ['school_class_id' => $fx['class']->id, 'subjects' => [$paper($fx['english'], '11:00')]])
        ->assertStatus(422)->assertJsonPath('code', 'exam_room_clash');
    $this->putJson($otherUrl, ['school_class_id' => $fx['class']->id, 'subjects' => [$paper($fx['english'], '14:00')]])->assertOk();
});

it('keeps papers with marks', function () {
    $fx = examFixture();
    signInAs(SystemRole::Admin);
    $enrollment = enrollStudent($fx);
    ExamMark::query()->create(['exam_id' => $fx['exam']->id, 'exam_subject_id' => $fx['paper']->id, 'student_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id, 'written' => 60, 'total' => 60, 'status' => 'draft']);
    $url = "/api/v1/admin/exams/{$fx['exam']->id}/subjects";

    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => []])->assertStatus(409)->assertJsonPath('code', 'exam_subject_has_marks');
    $this->putJson($url, ['school_class_id' => $fx['class']->id, 'subjects' => [['subject_id' => $fx['subject']->id, 'total_marks' => 50, 'pass_marks' => 17]]])
        ->assertStatus(422)->assertJsonValidationErrors('subjects.0.written_max');
    $this->postJson("/api/v1/admin/exams/{$fx['exam']->id}/status", ['status' => 'draft'])->assertStatus(409)->assertJsonPath('code', 'exam_has_marks');
    $this->deleteJson("/api/v1/admin/exams/{$fx['exam']->id}")->assertStatus(409)->assertJsonPath('code', 'exam_has_marks');
});

it('fills rooms with candidates in roll order', function () {
    $fx = examFixture();
    signInAs(SystemRole::Admin);
    foreach (range(1, 3) as $roll) {
        enrollStudent($fx, roll: $roll);
    }
    $small = Classroom::factory()->create(['name' => 'Room A', 'capacity' => 2]);
    $second = Classroom::factory()->create(['name' => 'Room B', 'capacity' => 2]);
    $url = "/api/v1/admin/exams/{$fx['exam']->id}/seat-plan";

    $this->postJson("$url/generate", ['school_class_ids' => [$fx['class']->id], 'classroom_ids' => [$small->id]])
        ->assertStatus(422)->assertJsonPath('code', 'not_enough_seats');

    $this->postJson("$url/generate", ['school_class_ids' => [$fx['class']->id], 'classroom_ids' => [$small->id, $second->id]])->assertOk()
        ->assertJsonCount(3, 'data')->assertJsonPath('data.0.roll_no', 1)->assertJsonPath('data.2.classroom.id', $second->id)->assertJsonPath('data.2.seat_no', 1);

    $this->getJson("$url?classroom_id={$second->id}")->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson($url)->assertNoContent();
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
});

it('does not let a teacher invigilate two rooms at once', function () {
    $fx = examFixture();
    signInAs(SystemRole::Admin);
    [$a, $b] = [Classroom::factory()->create(), Classroom::factory()->create()];
    $url = "/api/v1/admin/exams/{$fx['exam']->id}/invigilators";
    $duty = ['teacher_id' => $fx['teacher']->id, 'date' => '2030-03-02', 'exam_subject_id' => $fx['paper']->id];

    $id = $this->postJson($url, $duty + ['classroom_id' => $a->id])->assertCreated()->assertJsonPath('data.exam_subject.start_time', '10:00')->json('data.id');
    $this->postJson($url, $duty + ['classroom_id' => $b->id])->assertStatus(422)->assertJsonPath('code', 'invigilator_clash');
    $this->postJson($url, ['teacher_id' => $fx['teacher']->id, 'date' => '2030-05-01', 'classroom_id' => $b->id])->assertStatus(422)->assertJsonValidationErrors('date');
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("$url/$id")->assertNoContent();
});

it('checks the exam permissions', function () {
    $fx = examFixture();

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/exams')->assertOk();
    $this->postJson("/api/v1/admin/exams/{$fx['exam']->id}/status", ['status' => 'draft'])->assertForbidden();

    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/exams')->assertForbidden();
});

it('shows students, parents and invigilators the routine', function () {
    $fx = examFixture();
    $child = guardianWithChild($fx);
    $student = $child['student'];
    $user = userWithRole(SystemRole::Student);
    $student->update(['user_id' => $user->id]);
    $room = Classroom::factory()->create(['name' => 'Hall']);
    $fx['exam']->seatPlans()->create(['classroom_id' => $room->id, 'student_id' => $student->id, 'seat_no' => 5]);
    $fx['exam']->invigilators()->create(['classroom_id' => $room->id, 'teacher_id' => $fx['teacher']->id, 'date' => '2030-03-02', 'exam_subject_id' => $fx['paper']->id]);

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/student/exams')->assertOk()
        ->assertJsonPath('data.0.papers.0.subject.id', $fx['subject']->id)->assertJsonPath('data.0.seat.seat_no', 5);

    Sanctum::actingAs($child['user']);
    $this->getJson("/api/v1/parent/children/{$student->id}/exams")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/parent/children/999999/exams')->assertNotFound();

    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson('/api/v1/teacher/exams')->assertOk()->assertJsonPath('data.0.classroom.name', 'Hall')->assertJsonPath('data.0.start_time', '10:00');

    Exam::query()->whereKey($fx['exam']->id)->update(['status' => 'draft']);
    $this->getJson('/api/v1/teacher/exams')->assertOk()->assertJsonCount(0, 'data');
});
