<?php

use App\Enums\SystemRole;
use App\Mail\AttendanceSummaryMail;
use App\Models\ClassTeacherAssignment;
use App\Models\EmailLog;
use App\Models\Guardian;
use App\Models\Holiday;
use App\Models\StudentAttendance;
use App\Models\StudentAttendanceCorrection;
use App\Models\Subject;
use App\Models\TeacherSubjectAssignment;
use App\Services\Attendance\AttendanceCalculator;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Mail::fake();
    // A Tuesday inside the 2030 fixture session; Friday/Saturday are the weekly off days.
    $this->travelTo('2030-01-08 10:00:00');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function markPayload(array $fx, array $statuses, array $overrides = []): array
{
    $entries = [];

    foreach ($statuses as $enrollmentId => $status) {
        $entries[] = ['student_enrollment_id' => $enrollmentId, 'status' => $status];
    }

    return array_merge(['section_id' => $fx['section']->id, 'date' => '2030-01-08', 'entries' => $entries], $overrides);
}

it('requires attendance permissions', function () {
    $fx = routineFixture();
    signInAs(SystemRole::Accountant);

    $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}")->assertForbidden();
    $this->postJson('/api/v1/admin/attendance/students', [])->assertForbidden();
});

it('shows a roll-ordered sheet and saves a day', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx, ['name' => 'One']);
    $two = enrollStudent($fx, ['name' => 'Two']);
    signInAs(SystemRole::Admin);

    $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}&date=2030-01-08")
        ->assertOk()->assertJsonCount(2, 'data.rows')->assertJsonPath('data.rows.0.name', 'One')->assertJsonPath('data.rows.0.status', null)->assertJsonPath('data.off_day', null);

    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present', $two->id => 'late']))
        ->assertOk()->assertJsonPath('data.created', 2)->assertJsonPath('data.absent', 0);

    $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}&date=2030-01-08")
        ->assertJsonPath('data.marked', 2)->assertJsonPath('data.rows.1.status', 'late');
});

it('updates a re-submitted sheet and keeps a correction history', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'absent']))->assertOk();
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present']))->assertOk()->assertJsonPath('data.updated', 1);

    expect(StudentAttendance::query()->count())->toBe(1)->and(StudentAttendanceCorrection::query()->count())->toBe(1);

    $id = StudentAttendance::query()->firstOrFail()->id;
    $this->putJson("/api/v1/admin/attendance/students/records/$id", ['status' => 'half_day'])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->putJson("/api/v1/admin/attendance/students/records/$id", ['status' => 'half_day', 'reason' => 'Left at noon'])
        ->assertOk()->assertJsonPath('data.status', 'half_day')->assertJsonCount(2, 'data.corrections')->assertJsonPath('data.corrections.0.reason', 'Left at noon');
    $this->getJson("/api/v1/admin/attendance/students/records/$id")->assertOk()->assertJsonCount(2, 'data.corrections');
});

it('blocks weekends, holidays, future dates and dates outside the session', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    Holiday::query()->create(['title' => 'Strike', 'start_date' => '2030-01-07', 'end_date' => '2030-01-07', 'type' => 'institution']);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present'], ['date' => '2030-01-04']))->assertUnprocessable()->assertJsonPath('code', 'attendance_holiday'); // Friday
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present'], ['date' => '2030-01-07']))->assertUnprocessable()->assertJsonPath('code', 'attendance_holiday');
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present'], ['date' => '2030-01-10']))->assertUnprocessable()->assertJsonPath('code', 'attendance_future_date');
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present'], ['date' => '2029-12-20']))->assertUnprocessable()->assertJsonPath('code', 'attendance_outside_session');
    expect(StudentAttendance::query()->count())->toBe(0);

    $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}&date=2030-01-04")->assertOk()->assertJsonPath('data.off_day', 'weekend');
    $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}&date=2030-01-07")->assertOk()->assertJsonPath('data.off_day', 'holiday');
});

it('refuses students that are not in the section and saves nothing', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present', 99999 => 'absent']))
        ->assertUnprocessable()->assertJsonPath('code', 'attendance_entry_invalid');
    expect(StudentAttendance::query()->count())->toBe(0);
});

it('keeps subject-wise attendance separate from daily attendance', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present']))->assertOk();
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'absent'], ['subject_id' => $fx['subject']->id]))->assertOk()->assertJsonPath('data.created', 1);

    expect(StudentAttendance::query()->count())->toBe(2);
    $this->getJson("/api/v1/admin/attendance/students/sheet?section_id={$fx['section']->id}&date=2030-01-08&subject_id={$fx['subject']->id}")->assertJsonPath('data.rows.0.status', 'absent');

    $other = Subject::factory()->create();
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present'], ['subject_id' => $other->id]))->assertUnprocessable()->assertJsonPath('code', 'subject_not_in_class');
});

it('e-mails guardians once when a student is absent', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    $guardian = Guardian::factory()->create(['email' => 'mum@school.test']);
    $silent = Guardian::factory()->create(['email' => 'silent@school.test']);
    $one->student->guardians()->attach($guardian->id, ['relation' => 'mother', 'is_primary' => true, 'can_receive_email' => true]);
    $one->student->guardians()->attach($silent->id, ['relation' => 'father', 'is_primary' => false, 'can_receive_email' => false]);
    signInAs(SystemRole::Admin);

    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'absent']))->assertOk()->assertJsonPath('data.absent', 1);
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'absent']))->assertOk();

    expect(EmailLog::query()->where('type', 'student_absent')->count())->toBe(1)
        ->and(EmailLog::query()->where('type', 'student_absent')->first()->recipient_email)->toBe('mum@school.test')
        ->and(EmailLog::query()->where('type', 'student_absent')->first()->status->value)->toBe('sent');
});

it('builds the monthly register with counts and percentage', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx, ['name' => 'One']);
    $two = enrollStudent($fx, ['name' => 'Two']);
    signInAs(SystemRole::Admin);

    foreach (['2030-01-06' => ['present', 'absent'], '2030-01-07' => ['late', 'absent'], '2030-01-08' => ['half_day', 'leave']] as $date => [$a, $b]) {
        $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => $a, $two->id => $b], ['date' => $date]))->assertOk();
    }

    $report = $this->getJson("/api/v1/admin/attendance/students/monthly?section_id={$fx['section']->id}&month=2030-01")->assertOk()
        ->assertJsonCount(3, 'data.days')->assertJsonPath('data.students.0.counts.present', 1)->assertJsonPath('data.students.0.percentage', 83.33)
        ->assertJsonPath('data.students.1.counts.absent', 2)->assertJsonPath('data.students.1.percentage', 0)->json('data');

    expect($report['students'][0]['by_date']['2030-01-07'])->toBe('late');
    $this->getJson("/api/v1/admin/attendance/students/monthly?section_id={$fx['section']->id}&month=2030-1")->assertUnprocessable();
});

it('calculates the attendance percentage', function () {
    expect(AttendanceCalculator::percentage(['present' => 8, 'absent' => 2, 'late' => 0, 'half_day' => 0, 'leave' => 0]))->toBe(80.0)
        ->and(AttendanceCalculator::percentage(['present' => 1, 'absent' => 0, 'late' => 1, 'half_day' => 2, 'leave' => 5]))->toBe(75.0)
        ->and(AttendanceCalculator::percentage(['present' => 0, 'absent' => 0, 'late' => 0, 'half_day' => 0, 'leave' => 3]))->toBe(0.0)
        ->and(AttendanceCalculator::counts(['present', 'present', 'absent', 'bogus']))->toMatchArray(['present' => 2, 'absent' => 1, 'late' => 0]);
});

it('queues the monthly summary e-mail for the guardians of a section', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    $guardian = Guardian::factory()->create(['email' => 'mum@school.test']);
    $one->student->guardians()->attach($guardian->id, ['relation' => 'mother', 'is_primary' => true, 'can_receive_email' => true]);
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$one->id => 'present']))->assertOk();

    $this->postJson('/api/v1/admin/attendance/students/monthly/email', ['section_id' => $fx['section']->id, 'month' => '2030-01'])->assertOk()->assertJsonPath('data.queued', 1);
    expect(EmailLog::query()->where('type', 'attendance_summary')->count())->toBe(1);
    Mail::assertSent(AttendanceSummaryMail::class, fn ($mail) => $mail->hasTo('mum@school.test') && $mail->percentage === 100.0);
});

// ---------------------------------------------------------------------------------------------
// Teacher panel and parent panel
// ---------------------------------------------------------------------------------------------

it('lets a class teacher mark daily attendance only for their own section', function () {
    $fx = routineFixture();
    $one = enrollStudent($fx);
    $teacher = actingAsTeacher();
    $query = "section_id={$fx['section']->id}&date=2030-01-08";

    $this->getJson("/api/v1/teacher/attendance/students/sheet?$query")->assertForbidden()->assertJsonPath('code', 'attendance_not_your_section');
    $this->postJson('/api/v1/teacher/attendance/students', markPayload($fx, [$one->id => 'present']))->assertForbidden();

    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $teacher->id]);
    $this->getJson("/api/v1/teacher/attendance/students/sheet?$query")->assertOk()->assertJsonCount(1, 'data.rows');
    $this->postJson('/api/v1/teacher/attendance/students', markPayload($fx, [$one->id => 'present']))->assertOk();

    // Subject-wise needs a subject assignment, which a class teacher does not automatically have.
    $this->postJson('/api/v1/teacher/attendance/students', markPayload($fx, [$one->id => 'present'], ['subject_id' => $fx['subject']->id]))->assertForbidden();
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'teacher_id' => $teacher->id, 'section_id' => $fx['section']->id, 'subject_id' => $fx['subject']->id]);
    $this->postJson('/api/v1/teacher/attendance/students', markPayload($fx, [$one->id => 'present'], ['subject_id' => $fx['subject']->id]))->assertOk();
});

it('shows a parent the attendance of their own child only', function () {
    $fx = routineFixture();
    $mine = guardianWithChild($fx);
    $stranger = enrollStudent($fx);
    signInAs(SystemRole::Admin);
    $this->postJson('/api/v1/admin/attendance/students', markPayload($fx, [$mine['student']->enrollments()->first()->id => 'present', $stranger->id => 'absent']))->assertOk();

    Sanctum::actingAs($mine['user']);
    $this->getJson("/api/v1/parent/children/{$mine['student']->id}/attendance?month=2030-01")->assertOk()
        ->assertJsonPath('data.counts.present', 1)->assertJsonPath('data.percentage', 100)->assertJsonCount(1, 'data.days');
    $this->getJson("/api/v1/parent/children/{$stranger->student_id}/attendance?month=2030-01")->assertNotFound();
    $this->getJson('/api/v1/parent/dashboard')->assertOk()->assertJsonPath('data.children.0.attendance_today', 'present');
});
