<?php

use App\Enums\SystemRole;
use App\Models\Lesson;
use App\Models\LessonDownload;
use App\Models\Section;
use App\Models\Subject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/Fixtures.php';

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2030-01-08 10:00:00');
});

it('manages chapters and topics within a teacher\'s own subjects', function () {
    $fx = learningFixture();
    Sanctum::actingAs($fx['teacher']->user);
    $query = "school_class_id={$fx['class']->id}&subject_id={$fx['subject']->id}";

    $chapter = $this->postJson('/api/v1/teacher/chapters', ['school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'title' => 'One'])
        ->assertCreated()->json('data.id');
    $this->postJson('/api/v1/teacher/chapters', ['school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'title' => 'One'])->assertJsonValidationErrors('title');
    $topic = $this->postJson("/api/v1/teacher/chapters/$chapter/topics", ['title' => 'Topic'])->assertCreated()->json('data.id');
    $this->putJson("/api/v1/teacher/topics/$topic", ['title' => 'Renamed'])->assertOk()->assertJsonPath('data.title', 'Renamed');
    $this->getJson("/api/v1/teacher/chapters?$query")->assertOk()->assertJsonPath('data.0.topics.0.title', 'Renamed');
    $this->getJson('/api/v1/teacher/chapters')->assertJsonValidationErrors(['school_class_id', 'subject_id']);

    $other = Subject::factory()->create();
    $this->postJson('/api/v1/teacher/chapters', ['school_class_id' => $fx['class']->id, 'subject_id' => $other->id, 'title' => 'X'])->assertForbidden()->assertJsonPath('code', 'not_your_subject');

    makeLesson($fx, ['chapter_id' => $chapter]);
    $this->deleteJson("/api/v1/teacher/chapters/$chapter")->assertConflict()->assertJsonPath('code', 'in_use');

    actingAsTeacher();
    $this->putJson("/api/v1/teacher/chapters/$chapter", ['title' => 'Stolen'])->assertNotFound();
    $this->deleteJson("/api/v1/teacher/topics/$topic")->assertNotFound();
});

it('lets a teacher write lessons only for assigned sections', function () {
    $fx = learningFixture();
    Sanctum::actingAs($fx['teacher']->user);
    $payload = ['school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'title' => 'Fractions', 'status' => 'published', 'publish_at' => '2030-01-09 08:00', 'teacher_id' => 999];

    $id = $this->postJson('/api/v1/teacher/lessons', $payload)->assertCreated()
        ->assertJsonPath('data.state', 'scheduled')->assertJsonPath('data.teacher_id', $fx['teacher']->id)
        ->assertJsonCount(1, 'data.sections')->assertJsonPath('data.sections.0.id', $fx['section']->id)->json('data.id');

    $this->postJson('/api/v1/teacher/lessons', ['section_ids' => [$fx['other']->id]] + $payload)->assertForbidden()->assertJsonPath('code', 'not_your_subject');
    $this->postJson('/api/v1/teacher/lessons', ['subject_id' => Subject::factory()->create()->id] + $payload)->assertForbidden();
    $this->putJson("/api/v1/teacher/lessons/$id", ['status' => 'archived', 'publish_at' => null] + $payload)->assertOk()->assertJsonPath('data.state', 'archived');
    $this->getJson('/api/v1/teacher/lessons?filter[state]=archived')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);

    actingAsTeacher();
    $this->getJson("/api/v1/teacher/lessons/$id")->assertNotFound();
    $this->deleteJson("/api/v1/teacher/lessons/$id")->assertNotFound();
    $this->getJson('/api/v1/teacher/lessons')->assertJsonCount(0, 'data');
});

it('needs permissions and a teacher on the admin side', function () {
    $fx = learningFixture();
    signInAs(SystemRole::Accountant);
    $this->getJson('/api/v1/admin/lessons')->assertForbidden();

    signInAs(SystemRole::Principal);
    $this->getJson('/api/v1/admin/lessons')->assertOk();
    $this->postJson('/api/v1/admin/lessons', [])->assertForbidden();

    signInAs(SystemRole::Admin);
    $payload = ['school_class_id' => $fx['class']->id, 'subject_id' => $fx['subject']->id, 'title' => 'Whole class', 'status' => 'published'];
    $this->postJson('/api/v1/admin/lessons', $payload)->assertJsonValidationErrors('teacher_id');
    $this->postJson('/api/v1/admin/lessons', $payload + ['teacher_id' => $fx['teacher']->id, 'section_ids' => [Section::factory()->create()->id]])
        ->assertUnprocessable()->assertJsonPath('code', 'section_class_mismatch');
    $this->postJson('/api/v1/admin/lessons', $payload + ['teacher_id' => $fx['teacher']->id])->assertCreated()->assertJsonCount(0, 'data.sections');
    $this->getJson("/api/v1/admin/lessons?filter[section_id]={$fx['other']->id}&search=Whole")->assertJsonCount(1, 'data');
});

it('validates materials by type and serves the files', function () {
    $fx = learningFixture();
    $lesson = makeLesson($fx);
    Sanctum::actingAs($fx['teacher']->user);
    $url = "/api/v1/teacher/lessons/{$lesson->id}/materials";
    $post = fn (array $data) => $this->post($url, $data, ['Accept' => 'application/json']);

    $post(['type' => 'pdf', 'title' => 'No file'])->assertJsonValidationErrors('file');
    $post(['type' => 'pdf', 'title' => 'Wrong', 'file' => UploadedFile::fake()->image('a.png')])->assertJsonValidationErrors('file');
    $post(['type' => 'video', 'title' => 'Big', 'file' => UploadedFile::fake()->create('v.mp4', 20481, 'video/mp4')])->assertJsonValidationErrors('file');
    $post(['type' => 'youtube', 'title' => 'Bad', 'url' => 'https://evil.test/watch'])->assertJsonValidationErrors('url');
    $post(['type' => 'drive', 'title' => 'Http', 'url' => 'http://drive.google.com/x'])->assertJsonValidationErrors('url');
    $post(['type' => 'note', 'title' => 'Empty'])->assertJsonValidationErrors('body');

    $post(['type' => 'youtube', 'title' => 'Video', 'url' => 'https://youtu.be/abc'])->assertCreated()->assertJsonPath('data.file', null)->assertJsonPath('data.sort_order', 1);
    $post(['type' => 'note', 'title' => 'Note', 'body' => 'Remember this'])->assertCreated()->assertJsonPath('data.body', 'Remember this');
    $id = $post(['type' => 'pdf', 'title' => 'Sheet', 'file' => UploadedFile::fake()->create('sheet.pdf', 20, 'application/pdf')])
        ->assertCreated()->assertJsonPath('data.file.name', 'sheet.pdf')->assertJsonPath('data.downloads_count', 0)->json('data.id');

    $this->getJson("/api/v1/teacher/lessons/{$lesson->id}")->assertOk()->assertJsonCount(3, 'data.materials')->assertJsonPath('data.materials_count', 3);
    $this->get("$url/$id/download")->assertOk()->assertDownload('sheet.pdf');
    $this->deleteJson("$url/$id")->assertNoContent();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('shows students only published lessons of their class and section, and tracks them', function () {
    $fx = learningFixture();
    $lesson = makeLesson($fx, ['title' => 'Mine']);
    makeLesson($fx, ['title' => 'Whole class'], []);
    $foreign = makeLesson($fx, ['title' => 'Section B'], [$fx['other']->id]);
    $draft = makeLesson($fx, ['title' => 'Draft', 'status' => 'draft']);
    $later = makeLesson($fx, ['title' => 'Later', 'publish_at' => '2030-01-09 08:00:00']);

    Sanctum::actingAs($fx['teacher']->user);
    $material = $this->post("/api/v1/teacher/lessons/{$lesson->id}/materials", ['type' => 'pdf', 'title' => 'Sheet', 'file' => UploadedFile::fake()->create('sheet.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])->json('data.id');

    actAsStudent($fx['a']);
    $this->getJson('/api/v1/student/lessons')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.completed_at', null);
    foreach ([$foreign, $draft, $later] as $hidden) {
        $this->getJson("/api/v1/student/lessons/{$hidden->id}")->assertNotFound();
    }
    $this->getJson("/api/v1/student/lessons/{$lesson->id}")->assertOk()->assertJsonCount(1, 'data.materials')->assertJsonMissingPath('data.materials.0.downloads_count');

    $first = $this->postJson("/api/v1/student/lessons/{$lesson->id}/complete")->assertOk()->json('data.completed_at');
    $this->travel(1)->hours();
    $this->postJson("/api/v1/student/lessons/{$lesson->id}/complete")->assertOk()->assertJsonPath('data.completed_at', $first);
    $this->get("/api/v1/student/lessons/{$lesson->id}/materials/$material/download")->assertOk()->assertDownload('sheet.pdf');
    expect(LessonDownload::query()->where('student_id', $fx['a']->student_id)->count())->toBe(1);

    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson("/api/v1/teacher/lessons/{$lesson->id}/progress")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.student_id', $fx['a']->student_id)->assertJsonPath('data.0.completed_at', $first)->assertJsonPath('data.0.downloads', 1);

    actAsStudent($fx['a']);
    $this->deleteJson("/api/v1/student/lessons/{$lesson->id}/complete")->assertOk()->assertJsonPath('data.completed_at', null);

    actAsStudent($fx['b']);
    $this->getJson('/api/v1/student/lessons')->assertJsonCount(2, 'data');
    $this->get("/api/v1/student/lessons/{$lesson->id}/materials/$material/download", ['Accept' => 'application/json'])->assertNotFound();
});

it('shows a guardian only their own child\'s lessons', function () {
    $fx = learningFixture();
    $parent = guardianWithChild($fx);
    $lesson = makeLesson($fx);
    makeLesson($fx, [], [$fx['other']->id]);
    Sanctum::actingAs($parent['user']);

    $this->getJson("/api/v1/parent/children/{$parent['student']->id}/lessons")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/parent/children/{$parent['student']->id}/lessons/{$lesson->id}")->assertOk();
    $this->getJson("/api/v1/parent/children/{$fx['b']->student_id}/lessons")->assertNotFound()->assertJsonPath('code', 'child_not_found');
    $this->getJson("/api/v1/student/lessons/{$lesson->id}")->assertForbidden();
    expect(Lesson::query()->count())->toBe(2);
});
