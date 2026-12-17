<?php

use App\Enums\SystemRole;
use App\Models\ClassTeacherAssignment;
use App\Models\LeaveApplication;
use App\Models\Teacher;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * Class teacher for section A, a guardian with one child there, and that child's own login.
 */
function engLeaveFixture(): array
{
    $fx = routineFixture();
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id]);
    $family = guardianWithChild($fx);
    $studentUser = User::factory()->withRole(SystemRole::Student)->create();
    $family['student']->forceFill(['user_id' => $studentUser->id])->save();

    return $fx + $family + ['studentUser' => $studentUser];
}

function engLeavePayload(array $overrides = []): array
{
    return array_merge([
        'leave_type' => 'sick', 'from_date' => now()->addDays(3)->toDateString(), 'to_date' => now()->addDays(4)->toDateString(), 'reason' => 'Fever',
    ], $overrides);
}

it('lets a student apply, rejects overlaps and cancels', function () {
    $fx = engLeaveFixture();
    Sanctum::actingAs($fx['studentUser']);

    $id = $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->assertCreated()
        ->assertJsonPath('data.days', 2)->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.applicant.role', 'student')
        ->assertJsonPath('data.student.id', $fx['student']->id)
        ->assertJsonPath('data.student.section.id', $fx['section']->id)
        ->assertJsonPath('data.student.roll_no', 1)
        ->json('data.id');

    $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->assertConflict()->assertJsonPath('code', 'leave_overlap');
    $this->getJson('/api/v1/student/leave-applications')->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/student/leave-applications/$id/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/student/leave-applications/$id/cancel")->assertConflict()->assertJsonPath('code', 'leave_not_pending');
});

it('limits a guardian to their own children and applications', function () {
    $fx = engLeaveFixture();
    $other = guardianWithChild($fx, 'other@school.test');
    Sanctum::actingAs($fx['user']);

    $this->postJson('/api/v1/parent/leave-applications', engLeavePayload())->assertUnprocessable()->assertJsonValidationErrors('student_id');
    $this->postJson('/api/v1/parent/leave-applications', engLeavePayload(['student_id' => $other['student']->id]))->assertNotFound()->assertJsonPath('code', 'child_not_found');
    $id = $this->postJson('/api/v1/parent/leave-applications', engLeavePayload(['student_id' => $fx['student']->id]))->assertCreated()
        ->assertJsonPath('data.applicant.role', 'guardian')->json('data.id');

    // The child cannot file the same days again, nor cancel what the parent filed.
    Sanctum::actingAs($fx['studentUser']);
    $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->assertConflict()->assertJsonPath('code', 'leave_overlap');
    $this->postJson("/api/v1/student/leave-applications/$id/cancel")->assertNotFound();

    Sanctum::actingAs($other['user']);
    $this->getJson('/api/v1/parent/leave-applications')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/parent/leave-applications/$id/cancel")->assertNotFound();

    Sanctum::actingAs($fx['user']);
    $this->getJson('/api/v1/parent/leave-applications')->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/parent/leave-applications/$id/cancel")->assertOk();
});

it('lets only the class teacher of the section review', function () {
    $fx = engLeaveFixture();
    Sanctum::actingAs($fx['studentUser']);
    $id = $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->json('data.id');

    $outsider = makeTeacher();
    Sanctum::actingAs($outsider->user);
    $this->getJson('/api/v1/teacher/student-leaves')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson("/api/v1/teacher/student-leaves/$id", ['status' => 'approved'])->assertNotFound();

    Sanctum::actingAs(Teacher::query()->findOrFail($fx['teacher']->id)->user);
    $this->getJson('/api/v1/teacher/student-leaves?filter[status]=pending')->assertJsonCount(1, 'data');
    $this->putJson("/api/v1/teacher/student-leaves/$id", ['status' => 'cancelled'])->assertUnprocessable();
    $this->putJson("/api/v1/teacher/student-leaves/$id", ['status' => 'approved', 'review_note' => 'Rest well'])
        ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.review_note', 'Rest well');
    $this->putJson("/api/v1/teacher/student-leaves/$id", ['status' => 'rejected'])->assertConflict()->assertJsonPath('code', 'leave_not_pending');
});

it('lets the office review with the student-leave permission only', function () {
    $fx = engLeaveFixture();
    Sanctum::actingAs($fx['studentUser']);
    $id = $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->json('data.id');

    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/student-leaves')->assertForbidden();

    signInWithPermissions(['students.leaves.read']);
    $this->getJson('/api/v1/admin/student-leaves?search='.urlencode($fx['student']->name))->assertOk()->assertJsonCount(1, 'data');
    $this->putJson("/api/v1/admin/student-leaves/$id", ['status' => 'approved'])->assertForbidden();

    signInAs(SystemRole::Principal);
    $this->putJson("/api/v1/admin/student-leaves/$id", ['status' => 'rejected', 'review_note' => 'Exam'])->assertOk()->assertJsonPath('data.status', 'rejected');
});

it('lists the latest leave dates first to reviewers', function () {
    $fx = engLeaveFixture();
    Sanctum::actingAs($fx['studentUser']);
    $later = $this->postJson('/api/v1/student/leave-applications', engLeavePayload(['from_date' => now()->addDays(10)->toDateString(), 'to_date' => now()->addDays(10)->toDateString()]))->json('data.id');
    $sooner = $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->json('data.id');

    Sanctum::actingAs(Teacher::query()->findOrFail($fx['teacher']->id)->user);
    $this->getJson('/api/v1/teacher/student-leaves')->assertJsonPath('data.0.id', $later)->assertJsonPath('data.1.id', $sooner);

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/student-leaves')->assertJsonPath('data.0.id', $later)->assertJsonPath('data.1.id', $sooner);
});

it('keeps student leave out of the teacher leave screens', function () {
    $fx = engLeaveFixture();
    Sanctum::actingAs($fx['studentUser']);
    $studentLeave = $this->postJson('/api/v1/student/leave-applications', engLeavePayload())->json('data.id');
    $teacherLeave = LeaveApplication::query()->create([
        'applicant_user_id' => $fx['teacher']->user_id, 'applicant_role' => 'teacher', 'leave_type' => 'casual',
        'from_date' => now()->addDay(), 'to_date' => now()->addDay(), 'days' => 1, 'reason' => 'x', 'status' => 'pending',
    ]);

    signInAs(SystemRole::Admin);
    $this->getJson('/api/v1/admin/leave-applications?filter[applicant_role]=student')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $teacherLeave->id);
    $this->getJson("/api/v1/admin/leave-applications/$studentLeave")->assertNotFound();
    $this->postJson("/api/v1/admin/leave-applications/$studentLeave/approve")->assertNotFound();
    $this->putJson("/api/v1/admin/student-leaves/{$teacherLeave->id}", ['status' => 'approved'])->assertNotFound();
});
