<?php

use App\Enums\SystemRole;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function engComplaint(array $overrides = []): array
{
    return array_merge(['category' => 'complaint', 'subject' => 'Water', 'body' => 'No drinking water on the second floor.'], $overrides);
}

it('keeps complaints private to their author', function () {
    $fx = routineFixture();
    $family = guardianWithChild($fx);
    $other = guardianWithChild($fx, 'other@school.test');
    $studentUser = User::factory()->withRole(SystemRole::Student)->create();
    $family['student']->forceFill(['user_id' => $studentUser->id])->save();

    Sanctum::actingAs($family['user']);
    $this->postJson('/api/v1/parent/complaints', engComplaint(['student_id' => $other['student']->id]))->assertNotFound();
    $this->postJson('/api/v1/parent/complaints', engComplaint(['category' => 'rant']))->assertUnprocessable();
    $parentId = $this->postJson('/api/v1/parent/complaints', engComplaint(['student_id' => $family['student']->id]))->assertCreated()
        ->assertJsonPath('data.status', 'open')->assertJsonPath('data.user.role', 'guardian')
        ->assertJsonPath('data.student.id', $family['student']->id)->json('data.id');

    Sanctum::actingAs($studentUser);
    $studentComplaintId = $this->postJson('/api/v1/student/complaints', engComplaint(['category' => 'feedback']))->assertCreated()
        ->assertJsonPath('data.user.role', 'student')->assertJsonPath('data.student.id', $family['student']->id)->json('data.id');
    $this->getJson('/api/v1/student/complaints')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $studentComplaintId);
    $this->getJson("/api/v1/student/complaints/$parentId")->assertNotFound();

    Sanctum::actingAs($other['user']);
    $this->getJson('/api/v1/parent/complaints')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/parent/complaints/$parentId")->assertNotFound();
});

it('lets the office answer with permission', function () {
    $fx = routineFixture();
    $family = guardianWithChild($fx);
    Sanctum::actingAs($family['user']);
    $id = $this->postJson('/api/v1/parent/complaints', engComplaint())->assertCreated()->assertJsonPath('data.student', null)->json('data.id');

    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/complaints')->assertForbidden();

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/complaints?filter[status]=open&filter[category]=complaint&search=water')->assertOk()->assertJsonCount(1, 'data');
    $this->putJson("/api/v1/admin/complaints/$id", ['status' => 'resolved'])->assertForbidden();

    $admin = signInAs(SystemRole::Admin);
    $this->putJson("/api/v1/admin/complaints/$id", ['status' => 'done'])->assertUnprocessable();
    $this->putJson("/api/v1/admin/complaints/$id", ['status' => 'resolved', 'response' => 'Fixed today.'])->assertOk()
        ->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.response', 'Fixed today.')->assertJsonPath('data.responder.id', $admin->id);
    $this->getJson("/api/v1/admin/complaints/$id")->assertOk()->assertJsonPath('data.id', $id);

    Sanctum::actingAs($family['user']);
    $this->getJson("/api/v1/parent/complaints/$id")->assertJsonPath('data.response', 'Fixed today.');
});
