<?php

use App\Enums\SystemRole;
use App\Models\Document;
use App\Models\HomeworkSubmission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/Fixtures.php';

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2030-01-08 10:00:00');
});

it('lets a teacher set homework only for an assigned section', function () {
    $fx = learningFixture();
    Sanctum::actingAs($fx['teacher']->user);
    $payload = ['school_class_id' => $fx['class']->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id, 'type' => 'assignment', 'title' => 'Essay', 'due_at' => '2030-01-12 18:00', 'allow_late' => false, 'status' => 'published'];

    $this->postJson('/api/v1/teacher/homeworks', ['section_id' => null] + $payload)->assertJsonValidationErrors('section_id');
    $this->postJson('/api/v1/teacher/homeworks', ['section_id' => $fx['other']->id] + $payload)->assertForbidden()->assertJsonPath('code', 'not_your_subject');
    $id = $this->postJson('/api/v1/teacher/homeworks', $payload)->assertCreated()->assertJsonPath('data.state', 'published')
        ->assertJsonPath('data.submissions_count', 0)->assertJsonMissingPath('data.submission')->json('data.id');

    $document = $this->post("/api/v1/teacher/homeworks/$id/documents", ['file' => UploadedFile::fake()->create('q.pdf', 5, 'application/pdf'), 'title' => 'Questions'], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');
    $this->get("/api/v1/teacher/homeworks/$id/documents/$document/download")->assertOk()->assertDownload('q.pdf');
    $this->getJson('/api/v1/teacher/homeworks?filter[type]=assignment')->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.documents');

    actingAsTeacher();
    $this->getJson("/api/v1/teacher/homeworks/$id")->assertNotFound();
    $this->get("/api/v1/teacher/homeworks/$id/documents/$document/download", ['Accept' => 'application/json'])->assertNotFound();

    signInAs(SystemRole::Principal);
    $this->getJson("/api/v1/admin/homeworks/$id")->assertOk();
    $this->deleteJson("/api/v1/admin/homeworks/$id")->assertForbidden();

    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/homeworks', ['section_id' => null] + $payload)->assertJsonValidationErrors('teacher_id');
    $this->deleteJson("/api/v1/admin/homeworks/$id/documents/$document")->assertNoContent();
});

it('runs a submission from hand-in to checking', function () {
    $fx = learningFixture();
    $homework = makeHomework($fx);
    $url = "/api/v1/student/homeworks/{$homework->id}";

    actAsStudent($fx['b']);
    $this->getJson($url)->assertNotFound();
    $this->postJson("$url/submit", ['body' => 'x'])->assertNotFound();

    actAsStudent($fx['a']);
    $this->getJson('/api/v1/student/homeworks?filter[pending]=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.submission', null)->assertJsonMissingPath('data.0.submissions_count');
    $this->postJson("$url/submit", [])->assertJsonValidationErrors(['body', 'files']);
    $this->post("$url/submit", ['files' => [UploadedFile::fake()->create('x.exe', 5, 'application/x-msdownload')]], ['Accept' => 'application/json'])->assertJsonValidationErrors('files.0');

    $document = $this->post("$url/submit", ['body' => 'Done', 'files' => [UploadedFile::fake()->create('answer.pdf', 5, 'application/pdf')]], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.submission.status', 'submitted')->assertJsonPath('data.submission.is_late', false)->json('data.submission.documents.0.id');
    $this->get("$url/submission/documents/$document/download")->assertOk()->assertDownload('answer.pdf');
    $this->getJson('/api/v1/student/homeworks?filter[pending]=1')->assertJsonCount(0, 'data');

    $submission = HomeworkSubmission::query()->firstOrFail()->id;
    Sanctum::actingAs($fx['teacher']->user);
    $this->deleteJson("/api/v1/teacher/homeworks/{$homework->id}")->assertConflict()->assertJsonPath('code', 'in_use');
    $this->getJson("/api/v1/teacher/homeworks/{$homework->id}/submissions")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.submission.body', 'Done');
    $this->get("/api/v1/teacher/homeworks/{$homework->id}/submissions/$submission/documents/$document/download")->assertOk();
    $grade = "/api/v1/teacher/homeworks/{$homework->id}/submissions/$submission";
    $this->putJson($grade, ['status' => 'checked', 'marks' => 11])->assertUnprocessable()->assertJsonPath('code', 'marks_too_high');
    $this->putJson($grade, ['status' => 'returned', 'feedback' => 'Redo question 2'])->assertOk()->assertJsonPath('data.status', 'returned');

    actAsStudent($fx['a']);
    $this->getJson('/api/v1/student/homeworks?filter[pending]=1')->assertJsonCount(1, 'data');
    // Text only: the earlier file stays.
    $this->postJson("$url/submit", ['body' => 'Fixed'])->assertOk()->assertJsonCount(1, 'data.submission.documents')->assertJsonPath('data.submission.feedback', 'Redo question 2');

    Sanctum::actingAs($fx['teacher']->user);
    $this->putJson($grade, ['status' => 'checked', 'marks' => 8.5, 'feedback' => 'Good'])->assertOk()->assertJsonPath('data.marks', 8.5);

    actAsStudent($fx['a']);
    $this->postJson("$url/submit", ['body' => 'Again'])->assertConflict()->assertJsonPath('code', 'submission_locked');
});

it('closes submissions unless late work is allowed', function () {
    $fx = learningFixture();
    $strict = makeHomework($fx, ['due_at' => '2030-01-07 12:00:00']);
    $lenient = makeHomework($fx, ['due_at' => '2030-01-07 12:00:00', 'allow_late' => true]);
    $closed = makeHomework($fx, ['status' => 'closed']);
    makeHomework($fx, ['status' => 'draft']);
    makeHomework($fx, ['publish_at' => '2030-01-09 08:00:00']);
    actAsStudent($fx['a']);

    $this->getJson('/api/v1/student/homeworks')->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/student/homeworks?filter[pending]=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $lenient->id);
    $this->postJson("/api/v1/student/homeworks/{$strict->id}/submit", ['body' => 'x'])->assertConflict()->assertJsonPath('code', 'homework_closed');
    $this->postJson("/api/v1/student/homeworks/{$closed->id}/submit", ['body' => 'x'])->assertConflict()->assertJsonPath('code', 'homework_closed');
    $this->postJson("/api/v1/student/homeworks/{$lenient->id}/submit", ['body' => 'x'])->assertOk()->assertJsonPath('data.submission.is_late', true)->assertJsonPath('data.is_overdue', true);
});

it('replaces the files on a resubmission', function () {
    $fx = learningFixture();
    $homework = makeHomework($fx);
    actAsStudent($fx['a']);
    $send = fn (string $name) => $this->post("/api/v1/student/homeworks/{$homework->id}/submit", ['files' => [UploadedFile::fake()->create($name, 5, 'application/pdf')]], ['Accept' => 'application/json'])->assertOk();

    $first = $send('first.pdf')->json('data.submission.documents.0.id');
    [, $old] = Document::query()->findOrFail($first)->storedFile();

    $send('second.pdf')->assertJsonCount(1, 'data.submission.documents')->assertJsonPath('data.submission.documents.0.name', 'second.pdf');

    Storage::disk('local')->assertMissing($old);
    expect(Document::query()->count())->toBe(1)->and(Storage::disk('local')->allFiles('media'))->toHaveCount(1);
});

it('keeps submissions private to the student and their guardian', function () {
    $fx = learningFixture();
    $homework = makeHomework($fx, ['section_id' => null]);
    $parent = guardianWithChild($fx);

    actAsStudent($fx['a']);
    $document = $this->post("/api/v1/student/homeworks/{$homework->id}/submit", ['files' => [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]], ['Accept' => 'application/json'])
        ->assertOk()->json('data.submission.documents.0.id');

    actAsStudent($fx['b']);
    $this->getJson("/api/v1/student/homeworks/{$homework->id}")->assertOk()->assertJsonPath('data.submission', null);
    $this->get("/api/v1/student/homeworks/{$homework->id}/submission/documents/$document/download", ['Accept' => 'application/json'])->assertNotFound();
    // A submission file is not an attachment of the homework itself.
    $this->get("/api/v1/student/homeworks/{$homework->id}/documents/$document/download", ['Accept' => 'application/json'])->assertNotFound();

    Sanctum::actingAs($parent['user']);
    $base = "/api/v1/parent/children/{$parent['student']->id}/homeworks";
    $this->getJson($base)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.submission', null);
    $this->getJson("$base/{$homework->id}")->assertOk();
    $this->getJson("/api/v1/parent/children/{$fx['a']->student_id}/homeworks")->assertNotFound();
});
