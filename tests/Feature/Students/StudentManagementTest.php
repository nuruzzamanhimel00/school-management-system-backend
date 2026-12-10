<?php

use App\Enums\SystemRole;
use App\Models\ClassSubject;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Models\Subject;
use App\Services\Students\EnrollmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Mail::fake();
});

function studentUpdatePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Updated Name', 'date_of_birth' => '2015-02-02', 'gender' => 'female', 'present_address' => 'Mirpur', 'permanent_address' => 'Mirpur',
        'emergency_contact_name' => 'Uncle', 'emergency_contact_phone' => '01712345679', 'admission_date' => '2030-01-02',
    ], $overrides);
}

it('lists students of the current session with filters and search', function () {
    $fx = routineFixture();
    $other = Section::factory()->create(['school_class_id' => $fx['class']->id, 'name' => 'B']);
    enrollStudent($fx, ['name' => 'Alpha One', 'student_uid' => 'STD-A']);
    enrollStudent($fx, ['name' => 'Beta Two']);
    $app = app(EnrollmentService::class);
    $app->enroll(Student::factory()->create(['name' => 'Gamma Three']), $fx['session']->id, $other, null, null, null);
    Student::factory()->create(['name' => 'Unplaced']);
    signInAs(SystemRole::Admin);

    $this->getJson('/api/v1/admin/students')->assertOk()->assertJsonCount(4, 'data');
    $this->getJson('/api/v1/admin/students?filter[section_id]='.$fx['section']->id)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/students?filter[school_class_id]='.$fx['class']->id.'&filter[section_id]='.$other->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Gamma Three');
    $this->getJson('/api/v1/admin/students?search=Alpha')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/students?search=STD-A')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/students?filter[section_id]='.$fx['section']->id.'&sort=-roll')->assertOk()->assertJsonPath('data.0.name', 'Beta Two');
    $this->getJson('/api/v1/admin/options/students?section_id='.$fx['section']->id)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.roll_no', 1);
});

it('shows and updates a student profile', function () {
    $fx = routineFixture();
    $enrollment = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->getJson("/api/v1/admin/students/{$enrollment->student_id}")->assertOk()
        ->assertJsonPath('data.enrollment.section.id', $fx['section']->id)->assertJsonPath('data.enrollment.roll_no', 1);

    $this->putJson("/api/v1/admin/students/{$enrollment->student_id}", studentUpdatePayload(['registration_no' => 'REG-1']))
        ->assertOk()->assertJsonPath('data.name', 'Updated Name')->assertJsonPath('data.registration_no', 'REG-1');

    Student::factory()->create(['registration_no' => 'REG-2']);
    $this->putJson("/api/v1/admin/students/{$enrollment->student_id}", studentUpdatePayload(['registration_no' => 'REG-2']))
        ->assertUnprocessable()->assertJsonValidationErrors('registration_no');
});

it('stores a photo and private documents', function () {
    Storage::fake('public');
    Storage::fake('local');
    $enrollment = enrollStudent(routineFixture());
    $id = $enrollment->student_id;
    signInAs(SystemRole::Admin);

    $this->post("/api/v1/admin/students/$id/photo", ['photo' => UploadedFile::fake()->image('p.png', 100, 100)], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertExists(Student::query()->find($id)->image()->getPathRelativeToRoot());

    $doc = $this->post("/api/v1/admin/students/$id/documents", ['file' => UploadedFile::fake()->create('birth.pdf', 100, 'application/pdf'), 'type' => 'birth_certificate'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.type', 'birth_certificate')->json('data');

    $this->get($doc['download_url'])->assertOk();
    $this->deleteJson("/api/v1/admin/students/$id/documents/{$doc['id']}")->assertNoContent();
});

it('changes the status and switches the login off for inactive students', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['applicant_email' => 'kid@school.test']) + ['section_id' => $fx['section']->id])->json('data.id');

    $this->putJson("/api/v1/admin/students/$id/status", ['status' => 'inactive'])->assertOk()->assertJsonPath('data.status', 'inactive')->assertJsonPath('data.account_status', 'inactive');
    $this->putJson("/api/v1/admin/students/$id/status", ['status' => 'transferred'])->assertUnprocessable();
    $this->putJson("/api/v1/admin/students/$id/status", ['status' => 'active'])->assertOk()->assertJsonPath('data.account_status', 'active');
    $this->putJson("/api/v1/admin/students/$id/status", ['status' => 'graduated'])->assertOk()->assertJsonPath('data.status', 'graduated');
});

it('moves a student between sections and checks the roll number', function () {
    $fx = routineFixture();
    $b = Section::factory()->create(['school_class_id' => $fx['class']->id, 'name' => 'B']);
    $first = enrollStudent($fx);
    $second = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->putJson("/api/v1/admin/students/{$first->student_id}/placement", ['roll_no' => 2])->assertUnprocessable()->assertJsonPath('code', 'roll_taken');
    $this->putJson("/api/v1/admin/students/{$first->student_id}/placement", ['roll_no' => 9])->assertOk()->assertJsonPath('data.enrollment.roll_no', 9);
    $this->putJson("/api/v1/admin/students/{$second->student_id}/placement", ['section_id' => $b->id])->assertOk()
        ->assertJsonPath('data.enrollment.section_id', $b->id)->assertJsonPath('data.enrollment.roll_no', 1);

    $otherClass = Section::factory()->create();
    $this->putJson("/api/v1/admin/students/{$first->student_id}/placement", ['section_id' => $otherClass->id])->assertUnprocessable()->assertJsonPath('code', 'section_class_mismatch');
});

it('assigns optional and fourth subjects', function () {
    $fx = routineFixture();
    $optional = Subject::factory()->create();
    $notOffered = Subject::factory()->create();
    ClassSubject::query()->create(['school_class_id' => $fx['class']->id, 'subject_id' => $optional->id, 'is_optional' => true]);
    $enrollment = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->getJson("/api/v1/admin/students/{$enrollment->student_id}")->assertJsonCount(1, 'data.enrollment.subjects');

    $this->putJson("/api/v1/admin/students/{$enrollment->student_id}/subjects", ['optional_subject_ids' => [$optional->id], 'fourth_subject_id' => $optional->id])->assertOk()
        ->assertJsonCount(2, 'data.enrollment.subjects');
    $this->putJson("/api/v1/admin/students/{$enrollment->student_id}/subjects", ['optional_subject_ids' => [$notOffered->id]])->assertUnprocessable()->assertJsonPath('code', 'optional_subject_invalid');
    $this->putJson("/api/v1/admin/students/{$enrollment->student_id}/subjects", ['optional_subject_ids' => [], 'fourth_subject_id' => $optional->id])->assertUnprocessable()->assertJsonPath('code', 'fourth_subject_invalid');
});

it('transfers a student internally and out of the school', function () {
    $fx = routineFixture();
    $b = Section::factory()->create(['school_class_id' => $fx['class']->id, 'name' => 'B']);
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['applicant_email' => 'kid@school.test']) + ['section_id' => $fx['section']->id])->json('data.id');

    $this->postJson("/api/v1/admin/students/$id/transfer", ['type' => 'internal', 'transfer_date' => '2030-02-01'])->assertUnprocessable()->assertJsonValidationErrors('to_section_id');
    $this->postJson("/api/v1/admin/students/$id/transfer", ['type' => 'internal', 'transfer_date' => '2030-02-01', 'to_section_id' => $b->id, 'reason' => 'Parents request'])->assertOk()
        ->assertJsonPath('data.enrollment.section_id', $b->id)->assertJsonPath('data.transfers.0.type', 'internal');

    $this->postJson("/api/v1/admin/students/$id/transfer", ['type' => 'out', 'transfer_date' => '2030-03-01', 'destination_school' => 'City School'])->assertOk()
        ->assertJsonPath('data.status', 'transferred')->assertJsonPath('data.enrollment.status', 'transferred')->assertJsonPath('data.account_status', 'inactive');

    expect(StudentTransfer::query()->count())->toBe(2);
    $this->postJson("/api/v1/admin/students/$id/transfer", ['type' => 'out', 'transfer_date' => '2030-03-02'])->assertUnprocessable()->assertJsonPath('code', 'student_no_enrollment');
});

it('creates a login for a student without one and resets the password', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/students', admissionPayload($fx) + ['section_id' => $fx['section']->id])->json('data.id');

    $this->postJson("/api/v1/admin/students/$id/account", ['email' => 'kid@school.test'])->assertOk()->assertJsonPath('data.email', 'kid@school.test');
    $this->postJson("/api/v1/admin/students/$id/account", ['email' => 'again@school.test'])->assertUnprocessable()->assertJsonPath('code', 'student_account_exists');
    $this->postJson("/api/v1/admin/students/$id/reset-password", ['password' => 'NewPass@123'])->assertNoContent();

    $this->postJson('/api/v1/auth/login', ['login' => 'kid@school.test', 'password' => 'NewPass@123'])->assertOk()->assertJsonPath('data.panel', 'student');
});

it('soft-deletes a student together with the login', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['applicant_email' => 'kid@school.test']) + ['section_id' => $fx['section']->id])->json('data.id');

    $this->deleteJson("/api/v1/admin/students/$id")->assertNoContent();
    $this->getJson("/api/v1/admin/students/$id")->assertNotFound();
    expect(Student::query()->withTrashed()->find($id)->user->trashed())->toBeTrue();
});

it('lets read-only roles view but not change students', function () {
    $fx = routineFixture();
    $enrollment = enrollStudent($fx);
    signInAs(SystemRole::Principal);

    $this->getJson('/api/v1/admin/students')->assertOk();
    $this->getJson("/api/v1/admin/students/{$enrollment->student_id}")->assertOk();
    $this->putJson("/api/v1/admin/students/{$enrollment->student_id}", studentUpdatePayload())->assertForbidden();
    $this->deleteJson("/api/v1/admin/students/{$enrollment->student_id}")->assertForbidden();
    $this->getJson('/api/v1/admin/admission-applications')->assertOk();
    $this->postJson('/api/v1/admin/students/promotion', [])->assertForbidden();
});
