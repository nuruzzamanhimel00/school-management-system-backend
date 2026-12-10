<?php

use App\Enums\SystemRole;
use App\Mail\ResultPublishedMail;
use App\Models\ClassSubject;
use App\Models\EmailLog;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\ExamType;
use App\Models\GradeScale;
use App\Models\Subject;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Services\Mail\EmailService;
use App\Services\Students\EnrollmentService;
use Database\Seeders\ExamSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(ExamSeeder::class);
    Queue::fake();
});

/**
 * A scheduled exam with two compulsory papers and one fourth-subject paper, and four students with
 * approved marks: first and tie are equal, weak fails one paper, gone missed everything.
 *
 * @return array<string, mixed>
 */
function resultFixture(): array
{
    $fx = routineFixture();
    $second = Subject::factory()->create();
    $fourth = Subject::factory()->create();
    ClassSubject::query()->create(['school_class_id' => $fx['class']->id, 'subject_id' => $second->id]);
    ClassSubject::query()->create(['school_class_id' => $fx['class']->id, 'subject_id' => $fourth->id, 'is_optional' => true]);

    $exam = Exam::query()->create([
        'academic_session_id' => $fx['session']->id, 'exam_type_id' => ExamType::query()->firstOrFail()->id, 'name' => 'Half Yearly 2030',
        'name_bn' => 'অর্ধ-বার্ষিক', 'start_date' => '2030-06-01', 'end_date' => '2030-06-20', 'status' => 'scheduled',
    ]);
    $exam->classes()->attach($fx['class']->id);

    $papers = [];

    foreach (['first' => $fx['subject']->id, 'second' => $second->id, 'fourth' => $fourth->id] as $key => $subjectId) {
        $papers[$key] = ExamSubject::query()->create([
            'exam_id' => $exam->id, 'school_class_id' => $fx['class']->id, 'subject_id' => $subjectId,
            'total_marks' => 100, 'pass_marks' => 33, 'written_max' => 100,
        ]);
    }

    $students = [];

    foreach (['first' => [85, 72, 90], 'tie' => [85, 72, 90], 'weak' => [20, 95, 90], 'gone' => [null, null, null]] as $name => $marks) {
        $enrollment = enrollStudent($fx, ['name' => ucfirst($name)]);
        app(EnrollmentService::class)->syncSubjects($enrollment, [$fourth->id], $fourth->id);

        foreach (array_values($papers) as $index => $paper) {
            $value = $marks[$index];
            ExamMark::query()->create([
                'exam_id' => $exam->id, 'exam_subject_id' => $paper->id, 'student_enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id,
                'written' => $value, 'total' => $value ?? 0, 'is_absent' => $value === null, 'status' => 'approved',
            ]);
        }

        $students[$name] = $enrollment;
    }

    return $fx + ['exam' => $exam, 'papers' => $papers, 'students' => $students];
}

function resultOf(array $fx, string $name): ExamResult
{
    return ExamResult::query()->where('exam_id', $fx['exam']->id)->where('student_enrollment_id', $fx['students'][$name]->id)->firstOrFail();
}

it('processes approved marks into GPA, grades and tied positions', function () {
    $fx = resultFixture();
    signInAs(SystemRole::Admin);

    $this->postJson("/api/v1/admin/results/{$fx['exam']->id}/process")->assertOk()
        ->assertJsonPath('data.0.candidates', 4)->assertJsonPath('data.0.processed', 4)->assertJsonPath('data.0.passed', 2)
        ->assertJsonPath('data.0.failed', 1)->assertJsonPath('data.0.absent', 1)->assertJsonPath('data.0.status', 'draft')
        ->assertJsonPath('data.0.pending', []);

    $first = resultOf($fx, 'first');
    // (5 + 4 + (5 - 2)) / 2 = 6 → capped at 5.00
    expect($first->gpa)->toBe('5.00')->and($first->grade)->toBe('A+')->and($first->total_marks)->toBe('247.00')
        ->and($first->class_position)->toBe(1)->and($first->section_position)->toBe(1)->and($first->group_position)->toBeNull()
        ->and(resultOf($fx, 'tie')->class_position)->toBe(1);

    $weak = resultOf($fx, 'weak');
    expect($weak->gpa)->toBe('0.00')->and($weak->grade)->toBe('F')->and($weak->result_status->value)->toBe('fail')
        ->and($weak->failed_subject_count)->toBe(1)->and($weak->class_position)->toBeNull()
        ->and(resultOf($fx, 'gone')->result_status->value)->toBe('absent');

    // Processing again replaces the rows instead of duplicating them.
    $this->postJson("/api/v1/admin/results/{$fx['exam']->id}/process", ['school_class_id' => $fx['class']->id])->assertOk();
    expect(ExamResult::query()->count())->toBe(4);

    $this->getJson("/api/v1/admin/results/{$fx['exam']->id}?filter[result_status]=pass")->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.gpa', '5.00');
    $this->getJson("/api/v1/admin/results/{$fx['exam']->id}?search=Weak")->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/results/{$fx['exam']->id}/merit-list?school_class_id={$fx['class']->id}")->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/admin/results/records/'.resultOf($fx, 'first')->id)->assertOk()
        ->assertJsonCount(3, 'data.subjects')->assertJsonPath('data.subjects.0.components.written', '85.00')
        ->assertJsonPath('data.subjects.2.is_optional', true)->assertJsonStructure(['data' => ['institution' => ['name']]]);
    $this->getJson('/api/v1/admin/results/exams')->assertJsonPath('data.0.id', $fx['exam']->id);
    $this->getJson('/api/v1/admin/results/students/'.$fx['students']['first']->student_id)->assertJsonCount(1, 'data');
});

it('refuses to process until every mark is approved and reports what is pending', function () {
    $fx = resultFixture();
    ExamMark::query()->where('exam_subject_id', $fx['papers']['second']->id)->where('student_enrollment_id', $fx['students']['weak']->id)->update(['status' => 'submitted']);
    signInAs(SystemRole::Admin);

    $this->postJson("/api/v1/admin/results/{$fx['exam']->id}/process")->assertStatus(422)->assertJsonPath('code', 'marks_not_approved');
    $this->getJson("/api/v1/admin/results/{$fx['exam']->id}/summary")->assertJsonPath('data.0.status', 'none')
        ->assertJsonPath('data.0.pending.0.status', 'mixed')->assertJsonCount(1, 'data.0.pending');
    $this->postJson("/api/v1/admin/results/{$fx['exam']->id}/approve")->assertStatus(422)->assertJsonPath('code', 'results_not_processed');
});

it('publishes approved results to students and guardians and can reopen them', function () {
    $fx = resultFixture();
    ['user' => $parent, 'student' => $child] = guardianWithChild($fx, 'dad@school.test');
    // The extra student must also have approved marks.
    $enrollment = $child->enrollments()->firstOrFail();

    foreach ($fx['papers'] as $paper) {
        if ($paper->id === $fx['papers']['fourth']->id) {
            continue;
        }

        ExamMark::query()->create(['exam_id' => $fx['exam']->id, 'exam_subject_id' => $paper->id, 'student_enrollment_id' => $enrollment->id, 'student_id' => $child->id, 'written' => 60, 'total' => 60, 'status' => 'approved']);
    }

    $studentUser = User::factory()->withRole(SystemRole::Student)->create(['email' => 'first@school.test']);
    $fx['students']['first']->student->forceFill(['user_id' => $studentUser->id])->save();

    $admin = signInAs(SystemRole::Admin);
    $url = "/api/v1/admin/results/{$fx['exam']->id}";
    $this->postJson("$url/process")->assertOk();
    $this->postJson("$url/publish")->assertStatus(422)->assertJsonPath('code', 'results_not_approved');
    $this->postJson("$url/approve")->assertOk()->assertJsonPath('data.0.status', 'approved');

    // Nothing is visible before publication.
    Sanctum::actingAs($studentUser);
    $this->getJson('/api/v1/student/results')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/student/results/'.resultOf($fx, 'first')->id)->assertNotFound();

    Sanctum::actingAs($admin);
    $this->postJson("$url/publish")->assertOk()->assertJsonPath('data.0.status', 'published');
    expect($fx['exam']->fresh()->status->value)->toBe('published');
    $this->assertDatabaseHas('email_logs', ['type' => 'result_published', 'recipient_email' => 'first@school.test']);
    $this->assertDatabaseHas('email_logs', ['type' => 'result_published', 'recipient_email' => 'dad@school.test']);
    $this->postJson("$url/process")->assertStatus(409)->assertJsonPath('code', 'exam_published');

    Mail::fake();
    app(EmailService::class)->deliver(EmailLog::query()->where('recipient_email', 'dad@school.test')->firstOrFail());
    Mail::assertSent(ResultPublishedMail::class, fn ($mail): bool => str_contains($mail->render(), 'GPA'));

    Sanctum::actingAs($studentUser);
    $id = resultOf($fx, 'first')->id;
    $this->getJson('/api/v1/student/results')->assertJsonCount(1, 'data')->assertJsonPath('data.0.gpa', '5.00');
    $this->getJson("/api/v1/student/results/$id")->assertOk()->assertJsonCount(3, 'data.subjects');
    $this->getJson('/api/v1/student/results/'.resultOf($fx, 'weak')->id)->assertNotFound();

    Sanctum::actingAs($parent);
    $own = ExamResult::query()->where('student_id', $child->id)->firstOrFail();
    $this->getJson("/api/v1/parent/children/{$child->id}/results")->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/parent/children/{$child->id}/results/{$own->id}")->assertOk();
    $this->getJson("/api/v1/parent/children/{$child->id}/results/$id")->assertNotFound();
    $this->getJson("/api/v1/parent/children/{$fx['students']['first']->student_id}/results")->assertNotFound();

    Sanctum::actingAs($admin);
    $this->postJson("$url/reopen")->assertStatus(422);
    $this->postJson("$url/reopen", ['reason' => 'Marking error'])->assertOk()->assertJsonPath('data.0.status', 'draft');
    expect($fx['exam']->fresh()->status->value)->toBe('scheduled');

    Sanctum::actingAs($studentUser);
    $this->getJson('/api/v1/student/results')->assertJsonCount(0, 'data');
});

it('will not approve results that no longer match the marks', function () {
    $fx = resultFixture();
    signInAs(SystemRole::Admin);
    $url = "/api/v1/admin/results/{$fx['exam']->id}";
    $this->postJson("$url/process")->assertOk();
    ExamMark::query()->where('student_enrollment_id', $fx['students']['first']->id)->update(['status' => 'draft']);

    $this->postJson("$url/approve")->assertStatus(409)->assertJsonPath('code', 'results_outdated');
});

it('keeps approval and publication to their own permissions', function () {
    $fx = resultFixture();
    signInWithPermissions(['results.processing.read', 'results.processing.create']);
    $url = "/api/v1/admin/results/{$fx['exam']->id}";

    $this->postJson("$url/process")->assertOk();
    $this->postJson("$url/approve")->assertForbidden();
    $this->postJson("$url/publish")->assertForbidden();
    $this->postJson("$url/reopen", ['reason' => 'x'])->assertForbidden();
});

it('shows a teacher the published results of assigned sections only', function () {
    $fx = resultFixture();
    signInAs(SystemRole::Admin);
    $url = "/api/v1/admin/results/{$fx['exam']->id}";
    $this->postJson("$url/process")->assertOk();
    $this->postJson("$url/approve")->assertOk();
    $this->postJson("$url/publish")->assertOk();

    Sanctum::actingAs($fx['teacher']->user);
    $this->getJson('/api/v1/teacher/results/exams')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/teacher/results?exam_id={$fx['exam']->id}")->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/teacher/results?exam_id={$fx['exam']->id}&section_id={$fx['section']->id}")->assertNotFound();

    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'teacher_id' => $fx['teacher']->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id]);
    $this->getJson('/api/v1/teacher/results/exams')->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/teacher/results?exam_id={$fx['exam']->id}&section_id={$fx['section']->id}")->assertJsonCount(4, 'data');
});

it('validates grade scale ranges and keeps one default', function () {
    signInAs(SystemRole::Admin);
    $range = fn (string $grade, float $min, float $max, float $point): array => ['grade' => $grade, 'min_percent' => $min, 'max_percent' => $max, 'grade_point' => $point];
    $payload = fn (array $ranges, array $extra = []): array => $extra + ['name' => 'Simple', 'optional_subject_threshold_point' => 2, 'ranges' => $ranges];

    foreach ([
        [$range('P', 40, 100, 5), $range('F', 0, 40, 0)],
        [$range('P', 41, 100, 5), $range('F', 0, 39.99, 0)],
        [$range('P', 40, 99, 5), $range('F', 0, 39.99, 0)],
        [$range('P', 40, 100, 5), $range('F', 1, 39.99, 0)],
        [$range('P', 40, 100, 5), $range('F', 0, 39.99, 1)],
    ] as $ranges) {
        $this->postJson('/api/v1/admin/grade-scales', $payload($ranges))->assertStatus(422)->assertJsonValidationErrors('ranges');
    }

    $valid = [$range('P', 40, 100, 5), $range('F', 0, 39.99, 0)];
    $id = $this->postJson('/api/v1/admin/grade-scales', $payload($valid))->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');
    $this->putJson("/api/v1/admin/grade-scales/$id", $payload($valid, ['is_default' => true]))->assertOk()->assertJsonPath('data.is_default', true);
    expect(GradeScale::query()->where('is_default', true)->count())->toBe(1);

    $this->putJson("/api/v1/admin/grade-scales/$id", $payload($valid, ['is_default' => false]))->assertStatus(422)->assertJsonPath('code', 'grade_scale_default_required');
    $this->deleteJson("/api/v1/admin/grade-scales/$id")->assertStatus(422)->assertJsonPath('code', 'grade_scale_default_required');
    $this->getJson('/api/v1/admin/grade-scales')->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $id);
});

it('freezes the ranges of a scale that produced results', function () {
    $fx = resultFixture();
    signInAs(SystemRole::Admin);
    $this->postJson("/api/v1/admin/results/{$fx['exam']->id}/process")->assertOk();
    $scale = $this->getJson('/api/v1/admin/grade-scales')->assertJsonPath('data.0.in_use', true)->json('data.0');

    $this->putJson("/api/v1/admin/grade-scales/{$scale['id']}", array_merge($scale, ['name' => 'Renamed']))->assertOk()->assertJsonPath('data.name', 'Renamed');
    $this->putJson("/api/v1/admin/grade-scales/{$scale['id']}", array_merge($scale, ['optional_subject_threshold_point' => 1]))
        ->assertStatus(409)->assertJsonPath('code', 'grade_scale_in_use');
    $this->deleteJson("/api/v1/admin/grade-scales/{$scale['id']}")->assertStatus(409)->assertJsonPath('code', 'grade_scale_in_use');
});
