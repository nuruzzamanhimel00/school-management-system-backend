<?php

use App\Enums\SystemRole;
use App\Mail\GenericMail;
use App\Models\ClassTeacherAssignment;
use App\Models\EmailLog;
use App\Models\Guardian;
use App\Models\Notice;
use App\Models\SchoolClass;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Mail::fake();
    Storage::fake('public');
    Storage::fake('local');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function noticePayload(array $overrides = []): array
{
    return array_merge(['title' => 'Eid holiday', 'body' => 'School closed.', 'type' => 'general', 'audience' => 'all'], $overrides);
}

it('requires notice permissions', function () {
    signInAs(SystemRole::Teacher);
    $this->getJson('/api/v1/admin/notices')->assertForbidden();

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/notices')->assertOk();
    $this->postJson('/api/v1/admin/notices', noticePayload())->assertForbidden();
});

it('creates a draft, publishes and unpublishes a notice', function () {
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/notices', noticePayload())->assertCreated()->assertJsonPath('data.state', 'draft')->json('data.id');
    $this->postJson("/api/v1/admin/notices/$id/publish")->assertOk()->assertJsonPath('data.state', 'published');
    $this->getJson('/api/v1/admin/notices?filter[state]=published')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/admin/notices/$id/unpublish")->assertOk()->assertJsonPath('data.state', 'draft');
    $this->putJson("/api/v1/admin/notices/$id", noticePayload(['title' => 'Changed']))->assertOk()->assertJsonPath('data.title', 'Changed');
    $this->deleteJson("/api/v1/admin/notices/$id")->assertNoContent();
    expect(Notice::query()->count())->toBe(0);
});

it('validates audience targets', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'class']))->assertUnprocessable()->assertJsonValidationErrors('school_class_id');
    $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'section']))->assertUnprocessable()->assertJsonValidationErrors('section_id');
    $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'bogus']))->assertUnprocessable()->assertJsonValidationErrors('audience');
    $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'section', 'section_id' => $fx['section']->id]))->assertCreated()
        ->assertJsonPath('data.school_class_id', $fx['section']->school_class_id);
});

it('publishes scheduled notices when their time comes and e-mails once', function () {
    $this->travelTo('2030-01-08 09:00:00');
    $teacher = makeTeacher();
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'teachers', 'send_email' => true, 'publish' => true, 'publish_at' => '2030-01-08 12:00:00']))
        ->assertCreated()->assertJsonPath('data.state', 'scheduled')->json('data.id');

    $this->artisan('notices:publish-due')->expectsOutputToContain('Published 0')->assertSuccessful();

    $this->travelTo('2030-01-08 12:01:00');
    $this->artisan('notices:publish-due')->expectsOutputToContain('Published 1')->assertSuccessful();
    $this->artisan('notices:publish-due')->expectsOutputToContain('Published 0')->assertSuccessful();

    expect(Notice::query()->findOrFail($id)->is_published)->toBeTrue()
        ->and(EmailLog::query()->where('type', 'notice')->count())->toBe(1)
        ->and(EmailLog::query()->where('type', 'notice')->first()->recipient_email)->toBe($teacher->user->email);

    // Publishing again (or unpublish → publish) never re-sends.
    $this->postJson("/api/v1/admin/notices/$id/publish")->assertOk();
    expect(EmailLog::query()->where('type', 'notice')->count())->toBe(1);
});

it('does not e-mail when send_email is off', function () {
    makeTeacher();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'teachers', 'publish' => true]))->assertCreated();
    expect(EmailLog::query()->count())->toBe(0);
});

it('stores a notice attachment privately and serves it to the right audience', function () {
    $fx = routineFixture();
    $mine = guardianWithChild($fx);
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/notices', noticePayload(['audience' => 'guardians', 'publish' => true]))->json('data.id');
    $doc = $this->post("/api/v1/admin/notices/$id/documents", ['file' => UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf'), 'type' => 'notice_attachment'], ['Accept' => 'application/json'])
        ->assertCreated()->json('data');
    $this->get("/api/v1/admin/notices/$id/documents/{$doc['id']}/download")->assertOk();

    Sanctum::actingAs($mine['user']);
    $this->get("/api/v1/parent/notices/$id/documents/{$doc['id']}/download")->assertOk();

    // A notice that is not for guardians cannot be reached through the parent panel.
    $teachersOnly = Notice::factory()->create(['audience' => 'teachers', 'is_published' => true, 'published_at' => now()]);
    $this->get("/api/v1/parent/notices/{$teachersOnly->id}/documents/{$doc['id']}/download")->assertNotFound();
});

it('shows each panel only the notices meant for it', function () {
    $fx = routineFixture();
    $mine = guardianWithChild($fx);
    $otherClass = SchoolClass::factory()->create();

    $make = fn (array $a) => Notice::factory()->create($a + ['is_published' => true, 'published_at' => now()]);
    $make(['title' => 'For all', 'audience' => 'all']);
    $make(['title' => 'For guardians', 'audience' => 'guardians']);
    $make(['title' => 'For teachers', 'audience' => 'teachers']);
    $make(['title' => 'For my class', 'audience' => 'class', 'school_class_id' => $fx['section']->school_class_id]);
    $make(['title' => 'For other class', 'audience' => 'class', 'school_class_id' => $otherClass->id]);
    $make(['title' => 'Draft', 'audience' => 'all', 'is_published' => false, 'published_at' => null]);
    $make(['title' => 'Expired', 'audience' => 'all', 'expires_at' => now()->subDay()]);

    Sanctum::actingAs($mine['user']);
    $titles = collect($this->getJson('/api/v1/parent/notices')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();
    expect($titles)->toBe(['For all', 'For guardians', 'For my class']);

    $teacher = actingAsTeacher();
    $this->getJson('/api/v1/teacher/notices')->assertOk()->assertJsonCount(2, 'data'); // all + teachers

    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $teacher->id]);
    $this->getJson('/api/v1/teacher/notices')->assertOk()->assertJsonCount(3, 'data'); // + their class
});

// ---------------------------------------------------------------------------------------------
// E-mail log, retry, failed jobs, compose
// ---------------------------------------------------------------------------------------------

it('composes an e-mail to guardians and teachers and logs each one', function () {
    $fx = routineFixture();
    $mine = guardianWithChild($fx);
    $silent = Guardian::factory()->create(['email' => 'silent@school.test']);
    enrollStudent($fx)->student->guardians()->attach($silent->id, ['relation' => 'father', 'is_primary' => true, 'can_receive_email' => false]);
    $teacher = makeTeacher();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/emails', ['audience' => 'guardians', 'section_id' => $fx['section']->id, 'subject' => 'PTA', 'body' => 'Meeting Friday'])
        ->assertStatus(202)->assertJsonPath('data.queued', 1);
    $this->postJson('/api/v1/admin/emails', ['audience' => 'teachers', 'teacher_ids' => [$teacher->id], 'subject' => 'Staff', 'body' => 'Hello'])->assertStatus(202)->assertJsonPath('data.queued', 1);
    $this->postJson('/api/v1/admin/emails', ['audience' => 'guardians', 'student_ids' => [999999], 'subject' => 'x', 'body' => 'y'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/emails', ['audience' => 'guardians', 'school_class_id' => SchoolClass::factory()->create()->id, 'subject' => 'x', 'body' => 'y'])
        ->assertUnprocessable()->assertJsonPath('code', 'no_recipients');

    $this->getJson('/api/v1/admin/email-logs?filter[type]=generic')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.status', 'sent');
    Mail::assertSent(GenericMail::class, fn ($mail) => $mail->hasTo($mine['guardian']->email));
});

it('records a failed delivery and retries it', function () {
    signInAs(SystemRole::Admin);
    $log = EmailLog::query()->create([
        'type' => 'generic', 'recipient_email' => 'x@school.test', 'recipient_name' => 'X', 'locale' => 'en', 'subject' => 'Hi',
        'payload' => ['subject' => 'Hi', 'body' => 'Body'], 'status' => 'failed', 'error' => 'Connection refused', 'attempts' => 3, 'queued_at' => now(),
    ]);

    $this->getJson('/api/v1/admin/email-logs?filter[status]=failed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.error', 'Connection refused');
    $this->postJson("/api/v1/admin/email-logs/{$log->id}/retry")->assertOk()->assertJsonPath('data.status', 'sent');
    $this->postJson("/api/v1/admin/email-logs/{$log->id}/retry")->assertConflict()->assertJsonPath('code', 'email_already_sent');
    expect($log->refresh()->sent_at)->not->toBeNull();
});

it('lists, retries and deletes failed queue jobs', function () {
    signInAs(SystemRole::Admin);
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'failed_at' => now(),
        'payload' => json_encode(['displayName' => 'App\\Jobs\\SendLoggedEmail']), 'exception' => "RuntimeException: boom\n#0 trace",
    ]);

    $this->getJson('/api/v1/admin/failed-jobs')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.job', 'App\\Jobs\\SendLoggedEmail')->assertJsonPath('data.0.error', 'RuntimeException: boom');
    $this->deleteJson("/api/v1/admin/failed-jobs/$uuid")->assertNoContent();
    $this->deleteJson("/api/v1/admin/failed-jobs/$uuid")->assertNotFound();
    $this->postJson('/api/v1/admin/failed-jobs/'.Str::uuid().'/retry')->assertNotFound();

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/failed-jobs')->assertForbidden();
});
