<?php

use App\Enums\SystemRole;
use App\Models\ClassRoutine;
use App\Models\ClassTeacherAssignment;
use App\Models\Notice;
use App\Models\ParentTeacherMeeting;
use App\Models\Section;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

it('schedules meetings and shows them to those concerned', function () {
    $fx = routineFixture();
    $family = guardianWithChild($fx);
    $other = guardianWithChild($fx, 'other@school.test');
    $outsider = makeTeacher();
    $base = ['scheduled_at' => '2030-02-01 10:00', 'mode' => 'in_person'];

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/meetings')->assertOk();
    $this->postJson('/api/v1/admin/meetings', $base + ['title' => 'x'])->assertForbidden();

    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/meetings', ['title' => 'Online', 'scheduled_at' => '2030-02-01 10:00', 'mode' => 'online'])
        ->assertUnprocessable()->assertJsonValidationErrors('meeting_url');
    $this->postJson('/api/v1/admin/meetings', $base + ['title' => 'Ends early', 'ends_at' => '2030-02-01 09:00'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    $this->postJson('/api/v1/admin/meetings', $base + ['title' => 'General'])->assertCreated()->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.teacher', null);
    $private = $this->postJson('/api/v1/admin/meetings', $base + ['title' => 'Private', 'teacher_id' => $fx['teacher']->id, 'student_id' => $family['student']->id])
        ->assertCreated()->assertJsonPath('data.teacher.id', $fx['teacher']->id)->assertJsonPath('data.student.id', $family['student']->id)->json('data.id');

    $this->putJson("/api/v1/admin/meetings/$private", $base + ['title' => 'Private', 'teacher_id' => $fx['teacher']->id, 'student_id' => $family['student']->id, 'status' => 'cancelled'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->getJson("/api/v1/admin/meetings/$private")->assertOk();
    $this->getJson('/api/v1/admin/meetings?filter[status]=cancelled')->assertJsonCount(1, 'data');

    Sanctum::actingAs($family['user']);
    $this->getJson('/api/v1/parent/meetings')->assertOk()->assertJsonCount(2, 'data');
    Sanctum::actingAs($other['user']);
    $this->getJson('/api/v1/parent/meetings')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'General');
    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson('/api/v1/teacher/meetings')->assertJsonCount(2, 'data');
    Sanctum::actingAs($outsider->user);
    $this->getJson('/api/v1/teacher/meetings')->assertJsonCount(1, 'data');

    signInAs(SystemRole::Admin);
    $this->deleteJson("/api/v1/admin/meetings/$private")->assertNoContent();
    expect(ParentTeacherMeeting::query()->count())->toBe(1);
});

it('shows a parent the child routine and teachers', function () {
    $fx = routineFixture();
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id]);
    ClassRoutine::query()->create(['academic_session_id' => $fx['session']->id] + routinePayload($fx));
    $family = guardianWithChild($fx);
    $other = guardianWithChild($fx, 'other@school.test');
    Sanctum::actingAs($family['user']);

    $this->getJson("/api/v1/parent/children/{$family['student']->id}/routine?date=2030-01-06")->assertOk()->assertJsonPath('data.items.0.subject.id', $fx['subject']->id);
    $this->getJson("/api/v1/parent/children/{$family['student']->id}/teachers")->assertOk()
        ->assertJsonPath('data.0.teacher.id', $fx['teacher']->id)->assertJsonPath('data.0.user_id', $fx['teacher']->user_id)->assertJsonPath('data.0.is_class_teacher', true);
    $this->getJson("/api/v1/parent/children/{$other['student']->id}/routine")->assertNotFound();
    $this->getJson("/api/v1/parent/children/{$other['student']->id}/teachers")->assertNotFound();
    $this->getJson('/api/v1/parent/events')->assertOk()->assertJsonCount(0, 'data');
});

it('lets a teacher post notices to their own sections only', function () {
    Mail::fake();
    $fx = routineFixture();
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id]);
    $elsewhere = Section::factory()->create(['school_class_id' => $fx['class']->id, 'name' => 'B']);
    $family = guardianWithChild($fx);
    $other = makeTeacher();
    Sanctum::actingAs($fx['teacher']->user);

    $this->postJson('/api/v1/teacher/class-notices', ['section_id' => $elsewhere->id, 'title' => 't', 'body' => 'b'])->assertForbidden()->assertJsonPath('code', 'not_your_section');
    $id = $this->postJson('/api/v1/teacher/class-notices', ['section_id' => $fx['section']->id, 'title' => 'Bring the lab book', 'body' => 'Tomorrow.'])
        ->assertCreated()->assertJsonPath('data.state', 'published')->assertJsonPath('data.audience', 'section')
        ->assertJsonPath('data.school_class_id', $fx['class']->id)->assertJsonPath('data.send_email', false)->json('data.id');
    $this->getJson('/api/v1/teacher/class-notices')->assertJsonCount(1, 'data');

    Sanctum::actingAs($family['user']);
    $this->getJson('/api/v1/parent/notices')->assertJsonPath('data.0.title', 'Bring the lab book');

    Sanctum::actingAs($other->user);
    $this->getJson('/api/v1/teacher/class-notices')->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/teacher/class-notices/$id")->assertNotFound();

    Sanctum::actingAs($fx['teacher']->user);
    $this->deleteJson("/api/v1/teacher/class-notices/$id")->assertNoContent();
    expect(Notice::query()->count())->toBe(0);
    Mail::assertNothingOutgoing();
});
