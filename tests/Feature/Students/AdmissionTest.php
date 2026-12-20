<?php

use App\Enums\SystemRole;
use App\Models\AcademicGroup;
use App\Models\AdmissionApplication;
use App\Models\ClassSubject;
use App\Models\EmailLog;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

it('requires admission permissions', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Accountant);

    $this->getJson('/api/v1/admin/admission-applications')->assertForbidden();
    $this->postJson('/api/v1/admin/students', admissionPayload($fx) + ['section_id' => $fx['section']->id])->assertForbidden();
});

it('records an application and lets the admin edit it while it is open', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.source', 'offline')
        ->assertJsonPath('data.application_no', 'APP-'.now()->year.'-0001')
        ->json('data.id');

    $this->putJson("/api/v1/admin/admission-applications/$id", admissionPayload($fx, ['applicant_name' => 'Rahim Khan']))
        ->assertOk()->assertJsonPath('data.applicant_name', 'Rahim Khan');

    $this->postJson("/api/v1/admin/admission-applications/$id/review")->assertOk()->assertJsonPath('data.status', 'under_review');
    $this->getJson('/api/v1/admin/admission-applications?filter[status]=under_review')->assertOk()->assertJsonCount(1, 'data');
});

it('validates the admission form', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx, [
        'guardian_phone' => '123', 'date_of_birth' => '2999-01-01', 'gender' => 'x', 'guardian_nid' => '12', 'blood_group' => 'Z',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['guardian_phone', 'date_of_birth', 'gender', 'guardian_nid', 'blood_group']);

    $this->postJson('/api/v1/admin/admission-applications', ['applicant_name' => 'x'])->assertUnprocessable();
});

it('approves an application: student, enrollment, guardian and compulsory subjects in one go', function () {
    $fx = routineFixture();
    $optional = Subject::factory()->create();
    ClassSubject::query()->create(['school_class_id' => $fx['class']->id, 'subject_id' => $optional->id, 'is_optional' => true]);
    signInAs(SystemRole::Admin);

    $id = $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx, ['guardian_email' => 'karim@school.test', 'applicant_email' => 'rahim@school.test']))->json('data.id');

    $response = $this->postJson("/api/v1/admin/admission-applications/$id/approve", [
        'section_id' => $fx['section']->id, 'optional_subject_ids' => [$optional->id], 'fourth_subject_id' => $optional->id,
    ])->assertCreated();

    $year = now()->year;
    $response->assertJsonPath('data.student_uid', "STD-$year-00001")
        ->assertJsonPath('data.admission_no', "ADM-$year-0001")
        ->assertJsonPath('data.enrollment.roll_no', 1)
        ->assertJsonPath('data.enrollment.status', 'active')
        ->assertJsonPath('data.guardians.0.relation', 'father')
        ->assertJsonPath('data.guardians.0.is_primary', true)
        ->assertJsonCount(2, 'data.enrollment.subjects');

    $student = Student::query()->firstOrFail();
    $enrollment = StudentEnrollment::query()->firstOrFail();
    expect($student->user->hasRole('student'))->toBeTrue()
        ->and($student->user->must_change_password)->toBeTrue()
        ->and($enrollment->subjects()->where('is_fourth_subject', true)->count())->toBe(1)
        ->and(Guardian::query()->firstOrFail()->user->hasRole('guardian'))->toBeTrue()
        ->and(AdmissionApplication::query()->firstOrFail()->status->value)->toBe('enrolled');

    // Account-creation mails (student + guardian) and the admission confirmation are logged and queued.
    expect(EmailLog::query()->where('type', 'account_created')->count())->toBe(2)
        ->and(EmailLog::query()->where('type', 'admission_confirmation')->count())->toBe(2);

    $this->postJson("/api/v1/admin/admission-applications/$id/approve", ['section_id' => $fx['section']->id])
        ->assertUnprocessable()->assertJsonPath('code', 'application_closed');
});

it('generates unique, sequential ids and roll numbers for several admissions', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    foreach (range(1, 4) as $n) {
        $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['applicant_name' => "Student $n", 'guardian_phone' => '0171234567'.$n]) + ['section_id' => $fx['section']->id])->assertCreated();
    }

    expect(Student::query()->pluck('student_uid')->unique()->count())->toBe(4)
        ->and(Student::query()->pluck('admission_no')->unique()->count())->toBe(4)
        ->and(StudentEnrollment::query()->orderBy('id')->pluck('roll_no')->all())->toBe([1, 2, 3, 4]);
});

it('skips identifiers that already exist', function () {
    $fx = routineFixture();
    Student::factory()->create(['student_uid' => 'STD-'.now()->year.'-00001', 'admission_no' => 'ADM-'.now()->year.'-0001']);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/students', admissionPayload($fx) + ['section_id' => $fx['section']->id])
        ->assertCreated()->assertJsonPath('data.student_uid', 'STD-'.now()->year.'-00002');
});

it('reuses an existing guardian for a sibling', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['guardian_email' => 'karim@school.test']) + ['section_id' => $fx['section']->id])->assertCreated();
    $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['applicant_name' => 'Sister', 'gender' => 'female', 'guardian_email' => 'karim@school.test']) + ['section_id' => $fx['section']->id])->assertCreated();

    expect(Guardian::query()->count())->toBe(1)
        ->and(Guardian::query()->first()->students()->count())->toBe(2)
        ->and(User::query()->where('email', 'karim@school.test')->count())->toBe(1);
});

it('leaves nothing behind when the admission fails midway', function () {
    $fx = routineFixture();
    enrollStudent($fx, [], 5);
    signInAs(SystemRole::Admin);

    // The roll number is already taken, which is only discovered while enrolling.
    $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['applicant_email' => 'new@school.test', 'guardian_email' => 'g@school.test']) + ['section_id' => $fx['section']->id, 'roll_no' => 5])
        ->assertUnprocessable()->assertJsonPath('code', 'roll_taken');

    expect(Student::query()->count())->toBe(1)
        ->and(AdmissionApplication::query()->count())->toBe(0)
        ->and(Guardian::query()->count())->toBe(0)
        ->and(User::query()->whereIn('email', ['new@school.test', 'g@school.test'])->count())->toBe(0)
        ->and(EmailLog::query()->count())->toBe(0);
});

it('refuses a full section, a section of another class and a group the class does not offer', function () {
    $fx = routineFixture();
    $fx['section']->update(['capacity' => 1]);
    enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/students', admissionPayload($fx) + ['section_id' => $fx['section']->id])->assertUnprocessable()->assertJsonPath('code', 'section_full');

    $other = Section::factory()->create();
    $this->postJson('/api/v1/admin/students', admissionPayload($fx) + ['section_id' => $other->id])->assertUnprocessable()->assertJsonPath('code', 'section_class_mismatch');

    $group = AcademicGroup::factory()->create();
    $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx, ['academic_group_id' => $group->id]))->assertUnprocessable()->assertJsonPath('code', 'group_not_offered');
});

it('rejects an application with a note and keeps it from being approved', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);
    $id = $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx))->json('data.id');

    $this->postJson("/api/v1/admin/admission-applications/$id/reject", [])->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/admin/admission-applications/$id/reject", ['note' => 'Seats are full'])->assertOk()
        ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.review_note', 'Seats are full');

    $this->postJson("/api/v1/admin/admission-applications/$id/approve", ['section_id' => $fx['section']->id])->assertUnprocessable();
    $this->putJson("/api/v1/admin/admission-applications/$id", admissionPayload($fx))->assertUnprocessable();
    expect(Student::query()->count())->toBe(0);
});

it('does not reuse an e-mail that belongs to another account', function () {
    $fx = routineFixture();
    $teacher = makeTeacher();
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx, ['applicant_email' => $teacher->user->email]))
        ->assertUnprocessable()->assertJsonValidationErrors('applicant_email');
});

it('allows custom student_uid on admission, approval and profile update while enforcing uniqueness', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Admin);

    $createdId = $this->postJson('/api/v1/admin/students', admissionPayload($fx, ['guardian_phone' => '01712345681']) + [
        'section_id' => $fx['section']->id,
        'student_uid' => 'STD-2026-90001',
    ])->assertCreated()->assertJsonPath('data.student_uid', 'STD-2026-90001')->json('data.id');

    $appId = $this->postJson('/api/v1/admin/admission-applications', admissionPayload($fx, ['applicant_name' => 'Second', 'guardian_phone' => '01712345682']))
        ->assertCreated()->json('data.id');

    // Duplicate student_uid is rejected when approving.
    $this->postJson("/api/v1/admin/admission-applications/$appId/approve", [
        'section_id' => $fx['section']->id,
        'student_uid' => 'STD-2026-90001',
    ])->assertUnprocessable()->assertJsonValidationErrors('student_uid');

    // Invalid characters in student_uid are rejected.
    $this->postJson("/api/v1/admin/admission-applications/$appId/approve", [
        'section_id' => $fx['section']->id,
        'student_uid' => 'STD 2026!',
    ])->assertUnprocessable()->assertJsonValidationErrors('student_uid');

    $secondId = $this->postJson("/api/v1/admin/admission-applications/$appId/approve", [
        'section_id' => $fx['section']->id,
        'student_uid' => 'STD-2026-90002',
    ])->assertCreated()->assertJsonPath('data.student_uid', 'STD-2026-90002')->json('data.id');

    $updatePayload = [
        'student_uid' => 'STD-2026-90002',
        'name' => 'Updated Student',
        'date_of_birth' => '2014-05-01',
        'gender' => 'male',
        'present_address' => 'Dhaka',
        'permanent_address' => 'Dhaka',
        'emergency_contact_name' => 'Father',
        'emergency_contact_phone' => '01712345681',
        'admission_date' => now()->toDateString(),
    ];

    // Cannot take another student's student_uid.
    $this->putJson("/api/v1/admin/students/$createdId", $updatePayload)
        ->assertUnprocessable()->assertJsonValidationErrors('student_uid');

    // Can update to a new unique custom student_uid.
    $this->putJson("/api/v1/admin/students/$createdId", ['student_uid' => 'STD-2026-90003'] + $updatePayload)
        ->assertOk()->assertJsonPath('data.student_uid', 'STD-2026-90003');

    // Keeping one's own student_uid on update succeeds.
    $this->putJson("/api/v1/admin/students/$secondId", $updatePayload)
        ->assertOk()->assertJsonPath('data.student_uid', 'STD-2026-90002');
});
