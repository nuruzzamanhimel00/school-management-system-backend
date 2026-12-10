<?php

use App\Models\ClassTeacherAssignment;
use App\Models\TeacherSubjectAssignment;
use Laravel\Sanctum\Sanctum;

/**
 * Teacher teaches the subject of section A; the guardian's child is enrolled there.
 */
function engMessageFixture(): array
{
    $fx = routineFixture();
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id, 'subject_id' => $fx['subject']->id]);

    return $fx + guardianWithChild($fx);
}

it('lists contacts on both sides', function () {
    $fx = engMessageFixture();
    $classTeacher = makeTeacher();
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $classTeacher->id]);

    Sanctum::actingAs($fx['user']);
    $this->getJson('/api/v1/parent/messages/contacts')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.user_id', $classTeacher->user_id)->assertJsonPath('data.0.is_class_teacher', true)
        ->assertJsonPath('data.1.user_id', $fx['teacher']->user_id)->assertJsonPath('data.1.subjects.0.id', $fx['subject']->id)
        ->assertJsonPath('data.1.student.id', $fx['student']->id);

    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson('/api/v1/teacher/messages/contacts')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user_id', $fx['user']->id)->assertJsonPath('data.0.relation', 'father');
});

it('carries a conversation and tracks unread messages', function () {
    $fx = engMessageFixture();

    Sanctum::actingAs($fx['user']);
    $id = $this->postJson('/api/v1/parent/messages', ['recipient_user_id' => $fx['teacher']->user_id, 'student_id' => $fx['student']->id, 'subject' => 'Math', 'body' => 'Hello'])
        ->assertCreated()->assertJsonPath('data.messages.0.mine', true)->assertJsonPath('data.with.user_id', $fx['teacher']->user_id)->json('data.id');

    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson('/api/v1/teacher/messages')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.student.id', $fx['student']->id);
    $this->getJson("/api/v1/teacher/messages/$id")->assertOk()->assertJsonPath('data.messages.0.mine', false);
    $this->getJson('/api/v1/teacher/messages')->assertJsonPath('data.0.unread', 0);
    $this->postJson("/api/v1/teacher/messages/$id/reply", ['body' => 'Hi there'])->assertCreated()->assertJsonCount(2, 'data.messages');

    Sanctum::actingAs($fx['user']);
    $this->getJson('/api/v1/parent/messages')->assertJsonPath('data.0.last_body', 'Hi there')->assertJsonPath('data.0.unread', 1)->assertJsonPath('meta.total', 1);
    $this->getJson("/api/v1/parent/messages/$id")->assertOk()->assertJsonCount(2, 'data.messages');
    $this->getJson('/api/v1/parent/messages')->assertJsonPath('data.0.unread', 0);
});

it('refuses people who are not connected through the child', function () {
    $fx = engMessageFixture();
    $outsider = makeTeacher();
    $other = guardianWithChild($fx, 'other@school.test');
    $payload = ['subject' => 'x', 'body' => 'y'];

    Sanctum::actingAs($fx['user']);
    // Not a teacher of the child; not the guardian's child.
    $this->postJson('/api/v1/parent/messages', $payload + ['recipient_user_id' => $outsider->user_id, 'student_id' => $fx['student']->id])->assertForbidden()->assertJsonPath('code', 'not_a_contact');
    $this->postJson('/api/v1/parent/messages', $payload + ['recipient_user_id' => $fx['teacher']->user_id, 'student_id' => $other['student']->id])->assertForbidden()->assertJsonPath('code', 'not_a_contact');
    $id = $this->postJson('/api/v1/parent/messages', $payload + ['recipient_user_id' => $fx['teacher']->user_id, 'student_id' => $fx['student']->id])->json('data.id');

    // Someone else's thread is not found.
    Sanctum::actingAs($other['user']);
    $this->getJson('/api/v1/parent/messages')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/parent/messages/$id")->assertNotFound();
    $this->postJson("/api/v1/parent/messages/$id/reply", ['body' => 'no'])->assertNotFound();

    Sanctum::actingAs($outsider->user);
    $this->getJson("/api/v1/teacher/messages/$id")->assertNotFound();
    $this->postJson('/api/v1/teacher/messages', $payload + ['recipient_user_id' => $fx['user']->id, 'student_id' => $fx['student']->id])->assertForbidden()->assertJsonPath('code', 'not_a_contact');

    // Once the teacher no longer teaches the section, neither side can continue.
    TeacherSubjectAssignment::query()->delete();
    Sanctum::actingAs($fx['user']);
    $this->postJson("/api/v1/parent/messages/$id/reply", ['body' => 'still there?'])->assertForbidden();
    Sanctum::actingAs($fx['teacher']->user);
    $this->postJson("/api/v1/teacher/messages/$id/reply", ['body' => 'no'])->assertForbidden();

    // An unlinked guardian loses the thread.
    $fx['student']->guardians()->detach($fx['guardian']->id);
    Sanctum::actingAs($fx['user']);
    $this->getJson("/api/v1/parent/messages/$id")->assertNotFound();
});
