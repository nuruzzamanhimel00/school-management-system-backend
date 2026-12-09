<?php

use App\Enums\SystemRole;
use App\Models\LeaveApplication;

function leavePayload(array $overrides = []): array
{
    return array_merge([
        'leave_type' => 'sick',
        'from_date' => now()->addDays(3)->toDateString(),
        'to_date' => now()->addDays(5)->toDateString(),
        'reason' => 'Fever',
    ], $overrides);
}

it('lets a teacher apply for leave and computes the days', function () {
    actingAsTeacher();

    $this->postJson('/api/v1/teacher/leave-applications', leavePayload())
        ->assertCreated()->assertJsonPath('data.days', 3)->assertJsonPath('data.status', 'pending');
});

it('validates leave applications', function () {
    actingAsTeacher();

    $this->postJson('/api/v1/teacher/leave-applications', leavePayload(['from_date' => now()->subDay()->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('from_date');
    $this->postJson('/api/v1/teacher/leave-applications', leavePayload(['to_date' => now()->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('to_date');
    $this->postJson('/api/v1/teacher/leave-applications', leavePayload(['leave_type' => 'holiday', 'reason' => '']))->assertUnprocessable()->assertJsonValidationErrors(['leave_type', 'reason']);
});

it('rejects overlapping leave but allows it again after cancelling', function () {
    actingAsTeacher();

    $id = $this->postJson('/api/v1/teacher/leave-applications', leavePayload())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/teacher/leave-applications', leavePayload(['from_date' => now()->addDays(4)->toDateString(), 'to_date' => now()->addDays(8)->toDateString()]))
        ->assertConflict()->assertJsonPath('code', 'leave_overlap');

    $this->postJson("/api/v1/teacher/leave-applications/$id/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/teacher/leave-applications/$id/cancel")->assertConflict()->assertJsonPath('code', 'leave_not_pending');
    $this->postJson('/api/v1/teacher/leave-applications', leavePayload())->assertCreated();
});

it('shows a teacher only their own leave applications', function () {
    $other = makeTeacher();
    LeaveApplication::query()->create(['applicant_user_id' => $other->user_id, 'applicant_role' => 'teacher', 'leave_type' => 'casual', 'from_date' => now()->addDay(), 'to_date' => now()->addDay(), 'days' => 1, 'reason' => 'x', 'status' => 'pending']);

    actingAsTeacher();
    $mine = $this->postJson('/api/v1/teacher/leave-applications', leavePayload())->json('data.id');

    $this->getJson('/api/v1/teacher/leave-applications')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine);
    $this->getJson('/api/v1/teacher/leave-applications/'.LeaveApplication::query()->where('applicant_user_id', $other->user_id)->value('id'))->assertNotFound();
});

it('lets an admin review a pending leave once', function () {
    $teacher = actingAsTeacher();
    $id = $this->postJson('/api/v1/teacher/leave-applications', leavePayload())->json('data.id');

    $admin = signInAs(SystemRole::Admin);
    $this->getJson('/api/v1/admin/leave-applications?filter[status]=pending')->assertJsonCount(1, 'data')->assertJsonPath('data.0.applicant.name', $teacher->user->name);

    $this->postJson("/api/v1/admin/leave-applications/$id/approve", ['note' => 'Get well soon'])
        ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.reviewed_by.id', $admin->id)->assertJsonPath('data.review_note', 'Get well soon');

    $this->postJson("/api/v1/admin/leave-applications/$id/reject")->assertConflict()->assertJsonPath('code', 'leave_not_pending');
});

it('lets the principal approve leave but nobody without permission', function () {
    $teacher = makeTeacher();
    $leave = LeaveApplication::query()->create(['applicant_user_id' => $teacher->user_id, 'applicant_role' => 'teacher', 'leave_type' => 'casual', 'from_date' => now()->addDay(), 'to_date' => now()->addDay(), 'days' => 1, 'reason' => 'x', 'status' => 'pending']);

    signInAs(SystemRole::Accountant);
    $this->postJson("/api/v1/admin/leave-applications/{$leave->id}/approve")->assertForbidden();

    signInAs(SystemRole::Principal);
    $this->postJson("/api/v1/admin/leave-applications/{$leave->id}/reject", ['note' => 'Exam week'])->assertOk()->assertJsonPath('data.status', 'rejected');
});
