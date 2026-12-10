<?php

use App\Enums\SystemRole;
use App\Models\CalendarEvent;
use App\Models\ClassRoutine;
use App\Models\ClassTeacherAssignment;
use App\Models\Document;
use App\Models\Notice;
use App\Models\StudentAttendance;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use Database\Seeders\AcademicDemoSeeder;
use Database\Seeders\AcademicSeeder;
use Database\Seeders\EngagementDemoSeeder;
use Database\Seeders\StudentDemoSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * A section with a class teacher who also teaches the subject, one student with a login and one routine class
 * on Sunday 2030-01-06.
 */
function engStudentFixture(): array
{
    $fx = routineFixture();
    ClassTeacherAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id]);
    TeacherSubjectAssignment::query()->create(['academic_session_id' => $fx['session']->id, 'section_id' => $fx['section']->id, 'teacher_id' => $fx['teacher']->id, 'subject_id' => $fx['subject']->id]);
    ClassRoutine::query()->create(['academic_session_id' => $fx['session']->id] + routinePayload($fx));

    $user = User::factory()->withRole(SystemRole::Student)->create();
    $enrollment = enrollStudent($fx, ['user_id' => $user->id]);

    return $fx + ['studentUser' => $user, 'enrollment' => $enrollment, 'student' => $enrollment->student];
}

it('shows the student dashboard for the signed-in student', function () {
    $fx = engStudentFixture();
    $this->travelTo('2030-01-06 09:00:00');

    StudentAttendance::query()->create([
        'academic_session_id' => $fx['session']->id, 'student_enrollment_id' => $fx['enrollment']->id, 'student_id' => $fx['student']->id,
        'school_class_id' => $fx['class']->id, 'section_id' => $fx['section']->id, 'date' => '2030-01-06', 'scope_key' => 'daily', 'status' => 'present',
    ]);
    Notice::factory()->create(['audience' => 'students', 'is_published' => true, 'published_at' => now(), 'title' => 'For students']);
    Notice::factory()->create(['audience' => 'teachers', 'is_published' => true, 'published_at' => now(), 'title' => 'For teachers']);
    CalendarEvent::query()->create(['academic_session_id' => $fx['session']->id, 'title' => 'Sports day', 'type' => 'event', 'start_date' => '2030-02-01']);

    Sanctum::actingAs($fx['studentUser']);

    $this->getJson('/api/v1/student/dashboard')->assertOk()
        ->assertJsonPath('data.student.id', $fx['student']->id)
        ->assertJsonPath('data.enrollment.section_id', $fx['section']->id)
        ->assertJsonCount(1, 'data.today_routine')
        ->assertJsonPath('data.attendance.month', '2030-01')
        ->assertJsonPath('data.attendance.counts.present', 1)
        ->assertJsonPath('data.pending_homework', 0)
        ->assertJsonCount(1, 'data.notices')
        ->assertJsonPath('data.notices.0.title', 'For students')
        ->assertJsonPath('data.events.0.title', 'Sports day');
});

it('shows profile, subjects, routine and attendance', function () {
    $fx = engStudentFixture();
    Sanctum::actingAs($fx['studentUser']);

    $this->getJson('/api/v1/student/profile')->assertOk()->assertJsonPath('data.id', $fx['student']->id)->assertJsonPath('data.enrollment.roll_no', 1);

    $this->getJson('/api/v1/student/subjects')->assertOk()
        ->assertJsonPath('data.0.subject.id', $fx['subject']->id)
        ->assertJsonPath('data.0.is_fourth', false)
        ->assertJsonPath('data.0.teachers.0.id', $fx['teacher']->id);

    $this->getJson('/api/v1/student/routine?date=2030-01-08')->assertOk()
        ->assertJsonPath('data.week_start', '2030-01-05')
        ->assertJsonPath('data.items.0.date', '2030-01-06')
        ->assertJsonPath('data.items.0.status', 'regular')
        ->assertJsonPath('data.items.0.regular_teacher.id', $fx['teacher']->id);

    $this->getJson('/api/v1/student/attendance?month=2030-01')->assertOk()->assertJsonPath('data.month', '2030-01')->assertJsonCount(0, 'data.days');
    $this->getJson('/api/v1/student/attendance?month=nope')->assertUnprocessable();
});

it('lists only current and upcoming events', function () {
    $fx = engStudentFixture();
    $this->travelTo('2030-03-10 09:00:00');

    foreach ([['Past', '2030-01-01', null], ['Running', '2030-03-09', '2030-03-11'], ['Next', '2030-04-01', null]] as [$title, $start, $end]) {
        CalendarEvent::query()->create(['academic_session_id' => $fx['session']->id, 'title' => $title, 'type' => 'event', 'start_date' => $start, 'end_date' => $end]);
    }

    Sanctum::actingAs($fx['studentUser']);

    $this->getJson('/api/v1/student/events')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Running')->assertJsonPath('data.1.title', 'Next');
});

it('serves only notice attachments the student may read', function () {
    Storage::fake('local');
    $fx = engStudentFixture();

    $attach = function (string $audience) {
        $notice = Notice::factory()->create(['audience' => $audience, 'is_published' => true, 'published_at' => now()]);
        $path = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')->store('documents/notice/'.$notice->id, 'local');
        $document = Document::query()->create(['documentable_type' => $notice->getMorphClass(), 'documentable_id' => $notice->id, 'type' => 'other', 'title' => 'a', 'disk' => 'local', 'path' => $path, 'original_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 10]);

        return "/api/v1/student/notices/{$notice->id}/documents/{$document->id}/download";
    };
    $mine = $attach('students');
    $theirs = $attach('teachers');

    Sanctum::actingAs($fx['studentUser']);

    $this->getJson('/api/v1/student/notices')->assertOk()->assertJsonCount(1, 'data');
    $this->get($mine)->assertOk();
    $this->getJson($theirs)->assertNotFound();
});

it('refuses other panels and accounts without a student profile', function () {
    signInAs(SystemRole::Guardian);
    $this->getJson('/api/v1/student/dashboard')->assertForbidden()->assertJsonPath('code', 'wrong_panel');

    signInAs(SystemRole::Student);
    $this->getJson('/api/v1/student/dashboard')->assertForbidden()->assertJsonPath('code', 'student_profile_missing');
});

it('seeds the demo data once and sends no mail', function () {
    Mail::fake();
    $this->seed([SuperAdminSeeder::class, AcademicSeeder::class, AcademicDemoSeeder::class, StudentDemoSeeder::class, EngagementDemoSeeder::class]);
    $this->seed(EngagementDemoSeeder::class);

    $user = User::query()->where('email', 'student1@school.test')->firstOrFail();
    expect($user->student)->not->toBeNull()
        ->and($user->student->guardians->pluck('email'))->toContain('guardian1@school.test');
    $this->assertDatabaseCount('parent_teacher_meetings', 3);
    $this->assertDatabaseCount('messages', 2);
    $this->assertDatabaseCount('complaints', 1);
    $this->assertDatabaseCount('leave_applications', 1);
    Mail::assertNothingOutgoing();
});
