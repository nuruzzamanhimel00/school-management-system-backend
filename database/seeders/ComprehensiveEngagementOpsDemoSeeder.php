<?php

namespace Database\Seeders;

use App\Enums\CertificateType;
use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use App\Enums\ContactStatus;
use App\Enums\EmailStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\MeetingMode;
use App\Enums\MeetingStatus;
use App\Enums\NoticeAudience;
use App\Enums\NoticeType;
use App\Models\AcademicSession;
use App\Models\ActivityLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Complaint;
use App\Models\ContactMessage;
use App\Models\EmailLog;
use App\Models\Guardian;
use App\Models\LeaveApplication;
use App\Models\Message;
use App\Models\Notice;
use App\Models\ParentTeacherMeeting;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use App\Services\Documents\DocumentService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Populates certificates, teacher & student leave applications, complaints, PTMs, message threads,
 * public contact messages, email logs, and notices with attachments across all roles and statuses.
 * Safe to run repeatedly.
 */
class ComprehensiveEngagementOpsDemoSeeder extends Seeder
{
    public function run(CertificateService $certificates, DocumentService $documents): void
    {
        $session = AcademicSession::current();
        $admin = User::query()->where('email', 'admin@school.test')->first();

        if ($session === null || $admin === null) {
            return;
        }

        $this->seedCertificates($certificates, $admin);
        $this->seedLeaveApplications($admin);
        $this->seedComplaints($admin);
        $this->seedMeetingsAndMessages($session, $admin);
        $this->seedContactMessagesAndEmailLogs($admin);
        $this->seedRichNoticesWithAttachments($admin, $documents);
        $this->seedSampleActivityLogs($admin);
    }

    private function seedCertificates(CertificateService $certificates, User $admin): void
    {
        if (Certificate::query()->exists()) {
            return;
        }

        $testimonial = CertificateTemplate::query()->where('type', CertificateType::Testimonial->value)->where('is_active', true)->first();
        $character = CertificateTemplate::query()->where('type', CertificateType::CharacterCertificate->value)->where('is_active', true)->first();
        $transferTpl = CertificateTemplate::query()->where('type', CertificateType::TransferCertificate->value)->where('is_active', true)->first();

        $activeStudents = Student::query()->where('status', 'active')->orderBy('id')->take(4)->get()->values();

        if ($testimonial !== null && $activeStudents->count() >= 2) {
            $cert1 = $certificates->issue([
                'certificate_template_id' => $testimonial->id,
                'subject_type' => 'student',
                'subject_id' => $activeStudents[0]->id,
                'issued_date' => now()->subDays(12)->toDateString(),
            ], $admin);

            // Second testimonial is issued and then revoked so both statuses can be tested
            $revokedCert = $certificates->issue([
                'certificate_template_id' => $testimonial->id,
                'subject_type' => 'student',
                'subject_id' => $activeStudents[1]->id,
                'issued_date' => now()->subDays(10)->toDateString(),
            ], $admin);
            $certificates->revoke($revokedCert, 'Re-issued with updated spelling correction.');
        }

        if ($character !== null && $activeStudents->count() >= 4) {
            $certificates->issue([
                'certificate_template_id' => $character->id,
                'subject_type' => 'student',
                'subject_id' => $activeStudents[2]->id,
                'issued_date' => now()->subDays(6)->toDateString(),
            ], $admin);

            $certificates->issue([
                'certificate_template_id' => $character->id,
                'subject_type' => 'student',
                'subject_id' => $activeStudents[3]->id,
                'issued_date' => now()->subDays(3)->toDateString(),
            ], $admin);
        }

        $transferred = Student::query()->where('status', 'transferred')->first();
        if ($transferTpl !== null && $transferred !== null) {
            $certificates->issue([
                'certificate_template_id' => $transferTpl->id,
                'subject_type' => 'student',
                'subject_id' => $transferred->id,
                'issued_date' => '2026-02-15',
            ], $admin);
        }
    }

    private function seedLeaveApplications(User $admin): void
    {
        $teachers = Teacher::query()->with('user')->orderBy('id')->take(4)->get()->values();
        $teacherLeaves = [
            [0, LeaveType::Casual, -10, -9, 'Personal family commitment out of Dhaka.', LeaveStatus::Approved, 'Approved by Principal.'],
            [1, LeaveType::Sick, 2, 3, 'Seasonal fever and doctor advised rest.', LeaveStatus::Pending, null],
            [2, LeaveType::Earned, 14, 17, 'Attending elder sister wedding ceremony.', LeaveStatus::Rejected, 'Exam invigilation schedule conflicts with requested dates.'],
            [3, LeaveType::Casual, 8, 8, 'Bank and passport office appointment.', LeaveStatus::Cancelled, 'Appointment rescheduled to weekend.'],
        ];

        foreach ($teacherLeaves as [$tIdx, $type, $fromOffset, $toOffset, $reason, $status, $note]) {
            $teacher = $teachers->get($tIdx);
            if ($teacher === null) {
                continue;
            }

            $from = now()->addDays($fromOffset)->toDateString();
            LeaveApplication::query()->firstOrCreate(
                ['applicant_user_id' => $teacher->user_id, 'applicant_role' => 'teacher', 'from_date' => $from],
                [
                    'leave_type' => $type->value,
                    'to_date' => now()->addDays($toOffset)->toDateString(),
                    'days' => abs($toOffset - $fromOffset) + 1,
                    'reason' => $reason,
                    'status' => $status->value,
                    'reviewed_by' => in_array($status, [LeaveStatus::Approved, LeaveStatus::Rejected], true) ? $admin->id : null,
                    'reviewed_at' => in_array($status, [LeaveStatus::Approved, LeaveStatus::Rejected], true) ? now()->subDay() : null,
                    'review_note' => $note,
                ],
            );
        }

        // Student leave applications across pending, approved, rejected (filed by students & guardians)
        $student1 = User::query()->where('email', 'student1@school.test')->first();
        $student2 = User::query()->where('email', 'student2@school.test')->first();
        $guardian2 = Guardian::query()->whereHas('user', fn ($q) => $q->where('email', 'guardian2@school.test'))->with('students')->first();

        if ($student1?->student !== null) {
            LeaveApplication::query()->firstOrCreate(
                ['applicant_user_id' => $student1->id, 'student_id' => $student1->student->id, 'status' => LeaveStatus::Approved->value],
                [
                    'applicant_role' => 'student',
                    'leave_type' => LeaveType::Sick->value,
                    'from_date' => now()->subDays(12)->toDateString(),
                    'to_date' => now()->subDays(11)->toDateString(),
                    'days' => 2,
                    'reason' => 'Recovered from mild viral fever.',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDays(11),
                    'review_note' => 'Medical slip attached and noted.',
                ],
            );
        }

        if ($student2?->student !== null) {
            LeaveApplication::query()->firstOrCreate(
                ['applicant_user_id' => $student2->id, 'student_id' => $student2->student->id, 'status' => LeaveStatus::Pending->value],
                [
                    'applicant_role' => 'student',
                    'leave_type' => LeaveType::Casual->value,
                    'from_date' => now()->addDays(4)->toDateString(),
                    'to_date' => now()->addDays(4)->toDateString(),
                    'days' => 1,
                    'reason' => 'Attending cousin convocation.',
                ],
            );
        }

        $g2Child = $guardian2?->students->first();
        if ($guardian2?->user_id !== null && $g2Child !== null) {
            LeaveApplication::query()->firstOrCreate(
                ['applicant_user_id' => $guardian2->user_id, 'student_id' => $g2Child->id, 'status' => LeaveStatus::Rejected->value],
                [
                    'applicant_role' => 'guardian',
                    'leave_type' => LeaveType::Other->value,
                    'from_date' => now()->addDays(15)->toDateString(),
                    'to_date' => now()->addDays(20)->toDateString(),
                    'days' => 6,
                    'reason' => 'Extended family vacation during term tests.',
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDay(),
                    'review_note' => 'Term assessments fall within these dates.',
                ],
            );
        }
    }

    private function seedComplaints(User $admin): void
    {
        $g1 = Guardian::query()->whereHas('user', fn ($q) => $q->where('email', 'guardian1@school.test'))->with('students')->first();
        $g2 = Guardian::query()->whereHas('user', fn ($q) => $q->where('email', 'guardian2@school.test'))->with('students')->first();
        $s1 = User::query()->where('email', 'student1@school.test')->first();

        $cases = [
            [$g1?->user_id, $g1?->students->first()?->id, ComplaintCategory::Complaint, 'Drinking water cooler pressure', 'Water cooler on the second floor flows slowly during tiffin break.', ComplaintStatus::InReview, 'Maintenance team has ordered a replacement valve.', 3],
            [$g2?->user_id, $g2?->students->first()?->id, ComplaintCategory::Feedback, 'Positive feedback on Bangla notes', 'The printable Bangla chapter notes helped my child prepare confidently.', ComplaintStatus::Resolved, 'Thank you for sharing! Conveyed to the Bangla department.', 5],
            [$s1?->id, $s1?->student?->id, ComplaintCategory::Complaint, 'Library fan switch repair', 'Ceiling fan #2 near the science shelf makes a clicking noise.', ComplaintStatus::Closed, 'Switch and capacitor replaced on Monday.', 8],
            [$g1?->user_id, $g1?->students->first()?->id, ComplaintCategory::Complaint, 'Morning bus drop-off congestion', 'Traffic cones near the west gate would keep drop-off safer.', ComplaintStatus::Open, null, 1],
            [$s1?->id, $s1?->student?->id, ComplaintCategory::Feedback, 'Request for extra math practice set', 'More geometry practice questions in the portal bank would be great.', ComplaintStatus::Resolved, 'Additional practice sets added by Mr. Rafiq Ahmed.', 6],
        ];

        foreach ($cases as [$userId, $studentId, $cat, $subject, $body, $status, $response, $daysAgo]) {
            if ($userId === null) {
                continue;
            }

            Complaint::query()->firstOrCreate(
                ['user_id' => $userId, 'subject' => $subject],
                [
                    'student_id' => $studentId,
                    'category' => $cat->value,
                    'body' => $body,
                    'status' => $status->value,
                    'response' => $response,
                    'responded_by' => $response !== null ? $admin->id : null,
                    'responded_at' => $response !== null ? now()->subDays($daysAgo) : null,
                ],
            );
        }
    }

    private function seedMeetingsAndMessages(AcademicSession $session, User $admin): void
    {
        $teachers = Teacher::query()->orderBy('id')->take(2)->get()->values();
        $g1 = Guardian::query()->whereHas('user', fn ($q) => $q->where('email', 'guardian1@school.test'))->with('students')->first();
        $g2 = Guardian::query()->whereHas('user', fn ($q) => $q->where('email', 'guardian2@school.test'))->with('students')->first();

        $extraMeetings = [
            ['Online Progress Sync: Class 6A', -7, MeetingMode::Online, MeetingStatus::Completed, 'https://meet.google.com/ptm-class-6a', null, $teachers->get(0)?->id, null, null],
            ['Monthly Fee & Scholarship Counselling', 6, MeetingMode::InPerson, MeetingStatus::Scheduled, null, 'Principal Conference Room', null, $g2?->students->first()?->id, $g2?->id],
            ['Science Exhibition Planning Meetup', -2, MeetingMode::InPerson, MeetingStatus::Cancelled, null, 'Science Lab Hall', $teachers->get(1)?->id, $g1?->students->first()?->id, $g1?->id],
        ];

        foreach ($extraMeetings as [$title, $dayOffset, $mode, $status, $url, $loc, $tId, $sId, $gId]) {
            ParentTeacherMeeting::query()->firstOrCreate(
                ['academic_session_id' => $session->id, 'title' => $title],
                [
                    'scheduled_at' => now()->addDays($dayOffset)->setTime(11, 0),
                    'ends_at' => now()->addDays($dayOffset)->setTime(12, 0),
                    'mode' => $mode->value,
                    'meeting_url' => $url,
                    'location' => $loc,
                    'teacher_id' => $tId,
                    'student_id' => $sId,
                    'guardian_id' => $gId,
                    'status' => $status->value,
                    'description' => 'Academic coordination and guardian update.',
                    'created_by' => $admin->id,
                ],
            );
        }

        // Seed 3 additional message threads between guardians, teachers, and admin (including unread messages)
        $nasrin = User::query()->where('email', 'nasrin.akter@school.test')->first();
        $rafiq = User::query()->where('email', 'rafiq.ahmed@school.test')->first();

        if ($g1?->user_id !== null && $nasrin !== null && ! Message::query()->where('subject', 'English reading progress')->exists()) {
            $t1 = Message::query()->create([
                'sender_user_id' => $g1->user_id,
                'recipient_user_id' => $nasrin->id,
                'student_id' => $g1->students->first()?->id,
                'subject' => 'English reading progress',
                'body' => 'Assalamu alaikum Madam, how is Rafi doing with English comprehension exercises?',
                'read_at' => now()->subDays(2),
            ]);
            Message::query()->create([
                'sender_user_id' => $nasrin->id,
                'recipient_user_id' => $g1->user_id,
                'student_id' => $g1->students->first()?->id,
                'parent_message_id' => $t1->id,
                'body' => 'Walaikum assalam. He is participating well in class. Encourage 15 minutes of daily reading aloud.',
                'read_at' => null,
            ]);
        }

        if ($g2?->user_id !== null && $rafiq !== null && ! Message::query()->where('subject', 'Math extra practice schedule')->exists()) {
            Message::query()->create([
                'sender_user_id' => $rafiq->id,
                'recipient_user_id' => $g2->user_id,
                'student_id' => $g2->students->first()?->id,
                'subject' => 'Math extra practice schedule',
                'body' => 'Please note the weekly math clinic holds every Tuesday at 1:30 PM.',
                'read_at' => null,
            ]);
        }
    }

    private function seedContactMessagesAndEmailLogs(User $admin): void
    {
        $contacts = [
            ['Tariqul Islam', 'tariqul@example.test', '01722111222', 'Class 7 Admission Inquiry 2026', 'Could you please share the seat availability and admission test syllabus for Class 7 Morning shift?', ContactStatus::New],
            ['Rehana Parvin', 'rehana@example.test', '01833222111', 'School Bus Route Query', 'Does the school transport cover Banani and Mohakhali DOHS areas?', ContactStatus::Read],
            ['Shafiqur Rahman', 'shafiq@example.test', '01911444555', 'Scholarship Eligibility Criteria', 'Would like to know the merit scholarship cutoff marks for Class 9 Science.', ContactStatus::Replied],
            ['Farhana Sultana', 'farhana.s@example.test', '01677888999', 'Campus Visit Request', 'We recently moved to Mirpur and would love to visit the campus next Sunday morning.', ContactStatus::New],
            ['Mahfuzur Rahman', 'mahfuz@example.test', '01799000111', 'Transfer Certificate Verification', 'Requesting confirmation on TC verification timeline for an incoming Class 8 student.', ContactStatus::Replied],
            ['Sabina Yasmin', 'sabina.y@example.test', '01844555666', 'ICT & Science Lab Facilities', 'Can parents inspect the computer lab facilities before submitting the online application?', ContactStatus::Read],
            ['Anisur Zaman', 'anis@example.test', '01555666777', 'Annual Sports Day Timing', 'What time do spectators and parents enter the playground on Sports Day?', ContactStatus::Replied],
            ['Nargis Begum', 'nargis@example.test', '01788333222', 'Duplicate Fee Receipt Copy', 'Seeking assistance to download the January session fee receipt from the parent portal.', ContactStatus::New],
        ];

        foreach ($contacts as [$name, $email, $phone, $subject, $msg, $status]) {
            ContactMessage::query()->firstOrCreate(
                ['email' => $email, 'subject' => $subject],
                [
                    'name' => $name,
                    'phone' => $phone,
                    'message' => $msg,
                    'status' => $status->value,
                    'ip_address' => '127.0.0.1',
                ],
            );
        }

        $emails = [
            ['result_published', 'guardian1@school.test', 'Abdul Karim', 'Half Yearly Examination 2026 Results Published', EmailStatus::Sent, null],
            ['fee_receipt', 'guardian1@school.test', 'Abdul Karim', 'Payment Receipt RCT-2026-00001 Confirmed', EmailStatus::Sent, null],
            ['admission_update', 'sumaiya@example.test', 'Sumaiya Akter', 'Admission Application APP-2026-0003 Approved', EmailStatus::Sent, null],
            ['attendance_monthly', 'guardian2@school.test', 'Mahmuda Begum', 'Monthly Attendance Summary — Class 6', EmailStatus::Sent, null],
            ['announcement', 'karim.hossain@school.test', 'Karim Hossain', 'Faculty Academic Review Briefing Notice', EmailStatus::Queued, null],
            ['fee_reminder', 'guardian3@school.test', 'Kamrul Islam', 'Monthly Tuition Due Reminder', EmailStatus::Failed, 'SMTP connection timed out after 30s (Mailtrap sandbox rate limit).'],
            ['announcement', 'student1@school.test', 'Rafi Hossain', 'Weekly Online Quiz Open for Submission', EmailStatus::Sent, null],
            ['result_published', 'guardian3@school.test', 'Kamrul Islam', 'First Term Class Test Marks Available', EmailStatus::Failed, 'Temporary 421 mailbox unavailable; eligible for retry.'],
        ];

        foreach ($emails as $idx => [$type, $email, $name, $subject, $status, $error]) {
            EmailLog::query()->firstOrCreate(
                ['recipient_email' => $email, 'subject' => $subject],
                [
                    'type' => $type,
                    'user_id' => User::query()->where('email', $email)->value('id'),
                    'recipient_name' => $name,
                    'locale' => 'en',
                    'payload' => ['demo' => true, 'index' => $idx + 1],
                    'status' => $status->value,
                    'attempts' => $status === EmailStatus::Queued ? 0 : 1,
                    'error' => $error,
                    'queued_at' => now()->subHours(($idx + 1) * 4),
                    'sent_at' => $status === EmailStatus::Sent ? now()->subHours(($idx + 1) * 4)->addMinutes(2) : null,
                ],
            );
        }
    }

    private function seedRichNoticesWithAttachments(User $admin, DocumentService $documents): void
    {
        $six = SchoolClass::query()->where('level', 6)->first();
        $extras = [
            ['Teachers Academic Council Meeting', 'শিক্ষক একাডেমিক কাউন্সিল সভা', NoticeType::Teacher, NoticeAudience::Teachers, null, true],
            ['Class 6 Science Project Guidelines', 'ষষ্ঠ শ্রেণির বিজ্ঞান প্রকল্প নির্দেশিকা', NoticeType::Student, NoticeAudience::ByClass, $six?->id, true],
            ['Guardian Portal Orientation Circular', 'অভিভাবক পোর্টাল ওরিয়েন্টেশন বিজ্ঞপ্তি', NoticeType::Guardian, NoticeAudience::Guardians, null, true],
            ['Upcoming Winter Sports Draft Notice', 'আসন্ন শীতকালীন ক্রীড়া খসড়া বিজ্ঞপ্তি', NoticeType::General, NoticeAudience::All, null, false],
        ];

        foreach ($extras as $idx => [$title, $bn, $type, $audience, $classId, $published]) {
            $notice = Notice::query()->firstOrCreate(
                ['title' => $title],
                [
                    'title_bn' => $bn,
                    'body' => "Detailed circular regarding {$title}. Please review the dates and instructions carefully.",
                    'body_bn' => "{$bn} সংক্রান্ত বিস্তারিত নির্দেশনা ও সময়সূচি অনুগ্রহ করে দেখে নিন।",
                    'type' => $type->value,
                    'audience' => $audience->value,
                    'school_class_id' => $classId,
                    'is_published' => $published,
                    'published_at' => $published ? now()->subDays($idx + 2) : null,
                    'created_by' => $admin->id,
                ],
            );

            if ($idx === 1 && $notice->documents()->doesntExist()) {
                $tmp = tempnam(sys_get_temp_dir(), 'pdf_');
                if ($tmp !== false) {
                    file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
                    $file = new UploadedFile($tmp, 'science-project-guidelines.pdf', 'application/pdf', null, true);
                    try {
                        $documents->store($notice, $file, 'notice_attachment', 'Science Project Guidelines', $admin);
                    } finally {
                        @unlink($tmp);
                    }
                }
            }
        }
    }

    private function seedSampleActivityLogs(User $admin): void
    {
        if (ActivityLog::query()->count() >= 35) {
            return;
        }

        $entries = [
            ['academic', 'session_checked', 'Verified 2026 academic session timetable and assignments.'],
            ['students', 'bulk_attendance_marked', 'Completed daily attendance sheet for Morning shift sections.'],
            ['results', 'merit_list_reviewed', 'Reviewed Half Yearly Examination Class 6 merit positions.'],
            ['fees', 'fines_applied', 'Ran scheduled overdue fine calculation for pending invoices.'],
            ['settings', 'preferences_verified', 'Confirmed academic weekend days and date display settings.'],
        ];

        foreach ($entries as $idx => [$module, $action, $desc]) {
            ActivityLog::query()->firstOrCreate(
                ['module' => $module, 'action' => $action, 'description' => $desc],
                [
                    'user_id' => $admin->id,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'DatabaseSeeder/CLI',
                    'created_at' => now()->subDays($idx + 1),
                ],
            );
        }
    }
}
