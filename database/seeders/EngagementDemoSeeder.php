<?php

namespace Database\Seeders;

use App\Enums\EnrollmentStatus;
use App\Enums\SystemRole;
use App\Models\AcademicSession;
use App\Models\Complaint;
use App\Models\Guardian;
use App\Models\LeaveApplication;
use App\Models\Message;
use App\Models\ParentTeacherMeeting;
use App\Models\Student;
use App\Models\User;
use App\Services\Engagement\TeacherStudentLinks;
use Illuminate\Database\Seeder;

/**
 * Local-only sample data for B4: a student login (student1@school.test, "Password@123"), parent-teacher meetings,
 * a message thread, a complaint and a pending student leave. Run after StudentDemoSeeder. Safe to run again;
 * no e-mails are queued.
 */
class EngagementDemoSeeder extends Seeder
{
    public function run(TeacherStudentLinks $links): void
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return;
        }

        $guardian = Guardian::query()->whereHas('user', fn ($q) => $q->where('email', 'guardian1@school.test'))->first();
        $student = $this->studentWithLogin($session->id, $guardian);

        if ($student === null) {
            return;
        }

        $admin = User::query()->where('email', 'admin@school.test')->first();
        $links = $links->teachersOf($student);
        $teacher = $links[0]['teacher'] ?? null;

        $this->meetings($session->id, $student, $teacher?->id, $admin?->id);

        if ($guardian?->user_id === null) {
            return;
        }

        if ($teacher !== null && ! Message::query()->exists()) {
            $thread = Message::query()->create([
                'sender_user_id' => $guardian->user_id, 'recipient_user_id' => $teacher->user_id, 'student_id' => $student->id,
                'subject' => 'Homework question', 'body' => 'Assalamu alaikum. Which chapter should my child revise this week?',
                'read_at' => now(),
            ]);

            Message::query()->create([
                'sender_user_id' => $teacher->user_id, 'recipient_user_id' => $guardian->user_id, 'student_id' => $student->id,
                'parent_message_id' => $thread->id, 'body' => 'Walaikum assalam. Please revise chapter two before Sunday.',
            ]);
        }

        if (! Complaint::query()->exists()) {
            Complaint::query()->create([
                'user_id' => $guardian->user_id, 'student_id' => $student->id, 'category' => 'feedback',
                'subject' => 'School gate timing', 'body' => 'It would help if the gate opened ten minutes earlier.', 'status' => 'open',
            ]);
        }

        if (! LeaveApplication::query()->where('student_id', $student->id)->exists()) {
            LeaveApplication::query()->create([
                'applicant_user_id' => $guardian->user_id, 'applicant_role' => 'guardian', 'student_id' => $student->id,
                'leave_type' => 'casual', 'from_date' => now()->addDays(5)->startOfDay(), 'to_date' => now()->addDays(6)->startOfDay(),
                'days' => 2, 'reason' => 'Family programme in the village.', 'status' => 'pending',
            ]);
        }
    }

    /**
     * The student behind student1@school.test: guardian 1's child if there is one, else any enrolled student.
     */
    private function studentWithLogin(int $sessionId, ?Guardian $guardian): ?Student
    {
        $user = User::query()->where('email', 'student1@school.test')->first();

        if ($user !== null) {
            return $user->student;
        }

        $enrolled = fn ($q) => $q->where('academic_session_id', $sessionId)->where('status', EnrollmentStatus::Active->value);

        $student = $guardian?->students()->whereNull('students.user_id')->whereHas('enrollments', $enrolled)->orderBy('students.id')->first()
            ?? Student::query()->whereNull('user_id')->whereHas('enrollments', $enrolled)->orderBy('id')->first();

        if ($student === null) {
            return null;
        }

        $user = User::query()->create([
            'name' => $student->name, 'email' => 'student1@school.test', 'password' => 'Password@123',
            'status' => 'active', 'email_verified_at' => now(),
        ]);
        $user->assignRole(SystemRole::Student->value);
        $student->forceFill(['user_id' => $user->id])->save();

        return $student;
    }

    private function meetings(int $sessionId, Student $student, ?int $teacherId, ?int $adminId): void
    {
        if (ParentTeacherMeeting::query()->exists()) {
            return;
        }

        $base = ['academic_session_id' => $sessionId, 'created_by' => $adminId];

        ParentTeacherMeeting::query()->create($base + [
            'title' => 'General parents meeting', 'scheduled_at' => now()->addDays(10)->setTime(10, 0), 'ends_at' => now()->addDays(10)->setTime(12, 0),
            'location' => 'School auditorium', 'mode' => 'in_person', 'status' => 'scheduled',
            'description' => 'Progress of the first term.',
        ]);
        ParentTeacherMeeting::query()->create($base + [
            'title' => 'Progress discussion', 'scheduled_at' => now()->addDays(4)->setTime(15, 30), 'mode' => 'online',
            'meeting_url' => 'https://meet.google.com/abc-defg-hij', 'teacher_id' => $teacherId, 'student_id' => $student->id, 'status' => 'scheduled',
        ]);
        ParentTeacherMeeting::query()->create($base + [
            'title' => 'Admission follow-up', 'scheduled_at' => now()->subDays(20)->setTime(11, 0), 'location' => 'Office',
            'mode' => 'in_person', 'student_id' => $student->id, 'status' => 'completed',
        ]);
    }
}
