<?php

use App\Models\LiveClass;

require_once __DIR__.'/Fixtures.php';

/**
 * @param  array<string, mixed>  $fx
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function livePayload(array $fx, array $overrides = []): array
{
    return $overrides + [
        'school_class_id' => $fx['class']->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id,
        'title' => 'Revision', 'scheduled_at' => '2030-01-09 10:00', 'platform' => 'zoom',
        'meeting_url' => 'https://zoom.us/j/1', 'meeting_password' => 'secret',
    ];
}

it('shows a class to the students of its section and hides the link when it is over', function (): void {
    $fx = onlineExamFixture();
    actAsExamTeacher($fx);

    $this->postJson('/api/v1/teacher/live-classes', livePayload($fx, ['section_id' => null]))->assertUnprocessable()->assertJsonValidationErrors('section_id');
    $this->postJson('/api/v1/teacher/live-classes', livePayload($fx, ['section_id' => $fx['other']->id]))->assertForbidden();
    $this->postJson('/api/v1/teacher/live-classes', livePayload($fx, ['meeting_url' => 'http://zoom.us/j/1']))->assertUnprocessable();
    $id = $this->postJson('/api/v1/teacher/live-classes', livePayload($fx))->assertCreated()->assertJsonPath('data.status', 'scheduled')->json('data.id');

    expect(LiveClass::query()->toBase()->value('meeting_password'))->not->toBe('secret');

    actAsStudent($fx['a']);
    $this->getJson('/api/v1/student/live-classes')->assertOk()
        ->assertJsonPath('data.0.meeting_password', 'secret')->assertJsonPath('data.0.can_edit', false);
    actAsStudent($fx['b']);
    $this->getJson('/api/v1/student/live-classes')->assertOk()->assertJsonCount(0, 'data');

    actAsExamTeacher($fx);
    $this->putJson("/api/v1/teacher/live-classes/$id", livePayload($fx, ['status' => 'completed']))->assertOk();

    actAsStudent($fx['a']);
    $this->getJson('/api/v1/student/live-classes')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/student/live-classes?when=past')->assertOk()
        ->assertJsonPath('data.0.meeting_url', null)->assertJsonPath('data.0.meeting_password', null);

    actingAsTeacher();
    $this->getJson("/api/v1/teacher/live-classes/$id")->assertNotFound();
});

it('lets the office schedule a class for any teacher', function (): void {
    $fx = onlineExamFixture();
    actAsExamAdmin();

    $this->postJson('/api/v1/admin/live-classes', livePayload($fx))->assertUnprocessable()->assertJsonValidationErrors('teacher_id');
    $id = $this->postJson('/api/v1/admin/live-classes', livePayload($fx, ['teacher_id' => $fx['teacher']->id, 'section_id' => null]))
        ->assertCreated()->assertJsonPath('data.teacher.id', $fx['teacher']->id)->json('data.id');

    $this->getJson('/api/v1/admin/live-classes?filter[when]=upcoming')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/live-classes?filter[when]=past')->assertOk()->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/admin/live-classes/$id")->assertNoContent();
});
