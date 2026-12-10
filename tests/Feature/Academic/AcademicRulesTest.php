<?php

use App\Enums\SystemRole;
use App\Models\AcademicGroup;
use App\Models\AcademicSession;
use App\Models\ClassSubject;
use App\Models\ClassTeacherAssignment;
use App\Models\Document;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Subject;
use App\Models\Syllabus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('keeps exactly one current academic session', function () {
    signInAs(SystemRole::Admin);
    $a = AcademicSession::factory()->create(['is_current' => true, 'status' => 'active']);

    $b = $this->postJson('/api/v1/admin/academic-sessions', ['name' => '2031', 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'is_current' => true])
        ->assertCreated()->assertJsonPath('data.is_current', true)->assertJsonPath('data.status', 'active')->json('data.id');

    expect(AcademicSession::query()->where('is_current', true)->pluck('id')->all())->toBe([$b]);

    $this->postJson("/api/v1/admin/academic-sessions/{$a->id}/make-current")->assertOk()->assertJsonPath('data.is_current', true);
    expect(AcademicSession::query()->where('is_current', true)->pluck('id')->all())->toBe([$a->id]);
});

it('validates session dates and unique names', function () {
    signInAs(SystemRole::Admin);
    AcademicSession::factory()->create(['name' => '2030']);

    $this->postJson('/api/v1/admin/academic-sessions', ['name' => '2030', 'start_date' => '2030-06-01', 'end_date' => '2030-01-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'end_date']);
});

it('blocks deleting a session that has data', function () {
    signInAs(SystemRole::Admin);
    $session = makeSession();
    ClassTeacherAssignment::query()->create(['academic_session_id' => $session->id, 'section_id' => Section::factory()->create()->id, 'teacher_id' => makeTeacher()->id]);

    $this->deleteJson("/api/v1/admin/academic-sessions/{$session->id}")->assertConflict()->assertJsonPath('code', 'in_use');
});

it('creates a class with offered groups and derives the stage from the level', function () {
    signInAs(SystemRole::Admin);
    $science = AcademicGroup::factory()->create(['name' => 'Science']);

    $this->postJson('/api/v1/admin/classes', ['name' => 'Class 11', 'level' => 11, 'group_ids' => [$science->id]])
        ->assertCreated()->assertJsonPath('data.stage', 'college')->assertJsonPath('data.groups.0.name', 'Science');

    $this->postJson('/api/v1/admin/classes', ['name' => 'Class Eleven', 'level' => 11])
        ->assertUnprocessable()->assertJsonValidationErrors('level');

    $this->postJson('/api/v1/admin/classes', ['name' => 'Class 13', 'level' => 13])
        ->assertUnprocessable()->assertJsonValidationErrors('level');
});

it('enforces unique section names per class and shift', function () {
    signInAs(SystemRole::Admin);
    $class = SchoolClass::factory()->create();
    $morning = Shift::factory()->create();
    $day = Shift::factory()->create();

    $payload = ['school_class_id' => $class->id, 'shift_id' => $morning->id, 'name' => 'A'];
    $this->postJson('/api/v1/admin/sections', $payload)->assertCreated()->assertJsonPath('data.class.id', $class->id);
    $this->postJson('/api/v1/admin/sections', $payload)->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/admin/sections', ['shift_id' => $day->id] + $payload)->assertCreated();

    // Sections without a shift are unique per class too.
    $this->postJson('/api/v1/admin/sections', ['school_class_id' => $class->id, 'name' => 'B'])->assertCreated();
    $this->postJson('/api/v1/admin/sections', ['school_class_id' => $class->id, 'name' => 'B'])->assertUnprocessable();
});

it('validates class subjects: group must be offered, no duplicates, pass marks not above full marks', function () {
    signInAs(SystemRole::Admin);
    $class = SchoolClass::factory()->create();
    $subject = Subject::factory()->create();
    $group = AcademicGroup::factory()->create();

    $this->postJson('/api/v1/admin/class-subjects', ['school_class_id' => $class->id, 'subject_id' => $subject->id, 'academic_group_id' => $group->id])
        ->assertUnprocessable()->assertJsonValidationErrors('academic_group_id');

    $payload = ['school_class_id' => $class->id, 'subject_id' => $subject->id, 'is_optional' => true, 'full_marks' => 100, 'pass_marks' => 33];
    $this->postJson('/api/v1/admin/class-subjects', $payload)->assertCreated()->assertJsonPath('data.is_optional', true)->assertJsonPath('data.full_marks', '100.00');
    $this->postJson('/api/v1/admin/class-subjects', $payload)->assertUnprocessable()->assertJsonValidationErrors('subject_id');
    $this->postJson('/api/v1/admin/class-subjects', ['subject_id' => Subject::factory()->create()->id, 'full_marks' => 50, 'pass_marks' => 60] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('pass_marks');

    $class->groups()->attach($group);
    $this->postJson('/api/v1/admin/class-subjects', ['school_class_id' => $class->id, 'subject_id' => $subject->id, 'academic_group_id' => $group->id])->assertCreated();
});

it('assigns one class teacher per section and session and rejects inactive teachers', function () {
    signInAs(SystemRole::Admin);
    $session = makeSession();
    $section = Section::factory()->create();
    $teacher = makeTeacher();

    $payload = ['academic_session_id' => $session->id, 'section_id' => $section->id, 'teacher_id' => $teacher->id];
    $this->postJson('/api/v1/admin/class-teachers', $payload)->assertCreated()->assertJsonPath('data.teacher.employee_id', $teacher->employee_id);
    $this->postJson('/api/v1/admin/class-teachers', ['teacher_id' => makeTeacher()->id] + $payload)->assertUnprocessable()->assertJsonValidationErrors('section_id');

    $resigned = makeTeacher(['employment_status' => 'resigned']);
    $this->postJson('/api/v1/admin/class-teachers', ['section_id' => Section::factory()->create()->id, 'teacher_id' => $resigned->id] + $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('teacher_id');
});

it('assigns a subject teacher only for subjects of the section class', function () {
    signInAs(SystemRole::Admin);
    $session = makeSession();
    $class = SchoolClass::factory()->create();
    $section = Section::factory()->create(['school_class_id' => $class->id]);
    $subject = Subject::factory()->create();
    $teacher = makeTeacher();

    $payload = ['academic_session_id' => $session->id, 'section_id' => $section->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id];

    $this->postJson('/api/v1/admin/teacher-subject-assignments', $payload)->assertUnprocessable()->assertJsonValidationErrors('subject_id');

    ClassSubject::query()->create(['school_class_id' => $class->id, 'subject_id' => $subject->id]);
    $this->postJson('/api/v1/admin/teacher-subject-assignments', $payload)->assertCreated();
    $this->postJson('/api/v1/admin/teacher-subject-assignments', ['teacher_id' => makeTeacher()->id] + $payload)->assertUnprocessable();
});

it('manages holidays and shows them on the merged calendar', function () {
    signInAs(SystemRole::Admin);
    $session = makeSession();

    $this->postJson('/api/v1/admin/holidays', ['title' => 'Victory Day', 'start_date' => '2030-12-16', 'end_date' => '2030-12-16', 'type' => 'public'])->assertCreated();
    $this->postJson('/api/v1/admin/holidays', ['title' => 'Bad', 'start_date' => '2030-12-16', 'end_date' => '2030-12-10', 'type' => 'public'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/calendar-events', ['academic_session_id' => $session->id, 'title' => 'Sports day', 'type' => 'event', 'start_date' => '2030-12-10'])->assertCreated();

    $this->getJson('/api/v1/admin/calendar?from=2030-12-01&to=2030-12-31')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Sports day')->assertJsonPath('data.1.source', 'holiday');
    $this->getJson('/api/v1/admin/calendar?from=2030-11-01&to=2030-11-30')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/calendar')->assertUnprocessable();
});

it('keeps syllabus files private and removes them with the syllabus', function () {
    Storage::fake('local');
    signInAs(SystemRole::Admin);
    $session = makeSession();

    $payload = ['academic_session_id' => $session->id, 'school_class_id' => SchoolClass::factory()->create()->id, 'subject_id' => Subject::factory()->create()->id, 'title' => 'Term 1', 'nctb_reference' => 'NCTB 2022'];
    $id = $this->postJson('/api/v1/admin/syllabi', $payload)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/admin/syllabi', $payload)->assertUnprocessable()->assertJsonValidationErrors('title');

    $doc = $this->post("/api/v1/admin/syllabi/$id/documents", ['file' => UploadedFile::fake()->create('term1.pdf', 200, 'application/pdf'), 'title' => 'Term 1 PDF'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.title', 'Term 1 PDF')->json('data');

    expect($doc)->not->toHaveKey('path')->and($doc['download_url'])->toContain("/syllabi/$id/documents/{$doc['id']}/download");
    Storage::disk('local')->assertExists(Document::query()->find($doc['id'])->storedFile()[1]);

    $this->get("/api/v1/admin/syllabi/$id/documents/{$doc['id']}/download")->assertOk()->assertDownload('term1.pdf');

    $this->post("/api/v1/admin/syllabi/$id/documents", ['file' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])->assertUnprocessable();

    $path = Document::query()->find($doc['id'])->storedFile()[1];
    $this->deleteJson("/api/v1/admin/syllabi/$id")->assertNoContent();
    Storage::disk('local')->assertMissing($path);
    expect(Syllabus::query()->count())->toBe(0);
});

it('does not let a read-only role upload syllabus files', function () {
    signInAs(SystemRole::Principal);
    $syllabus = Syllabus::query()->create(['academic_session_id' => makeSession()->id, 'school_class_id' => SchoolClass::factory()->create()->id, 'subject_id' => Subject::factory()->create()->id, 'title' => 'T']);

    $this->post("/api/v1/admin/syllabi/{$syllabus->id}/documents", ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertForbidden();
});
