<?php

namespace App\Services\Mail;

use App\Enums\AttendanceStatus;
use App\Enums\ResultStatus;
use App\Enums\SystemRole;
use App\Exceptions\DomainException;
use App\Mail\AccountCreatedMail;
use App\Mail\AdmissionConfirmationMail;
use App\Mail\AttendanceSummaryMail;
use App\Mail\GenericMail;
use App\Mail\NoticeMail;
use App\Mail\ResultPublishedMail;
use App\Mail\StudentAbsentMail;
use App\Models\EmailLog;
use App\Models\ExamResult;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Support\SettingsRepository;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Password;

/**
 * Turns an `email_logs` row (type + payload) back into a Mailable. Keeping the payload to ids means a
 * retry always renders fresh data, and nothing sensitive (passwords, tokens) sits in the log.
 */
class MailFactory
{
    public const TYPES = ['account_created', 'admission_confirmation', 'student_absent', 'attendance_summary', 'notice', 'generic', 'result_published'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function subject(string $type, array $payload, string $locale): string
    {
        $school = $this->school();

        return match ($type) {
            'account_created' => __('mail.account_created.subject', ['school' => $school], $locale),
            'admission_confirmation' => __('mail.admission_confirmation.subject', ['school' => $school], $locale),
            'student_absent' => __('mail.student_absent.subject', ['name' => (string) ($payload['student_name'] ?? ''), 'date' => (string) ($payload['date'] ?? '')], $locale),
            'attendance_summary' => __('mail.attendance_summary.subject', ['name' => (string) ($payload['student_name'] ?? ''), 'month' => (string) ($payload['month'] ?? '')], $locale),
            'notice' => (string) ($locale === 'bn' && ! empty($payload['title_bn']) ? $payload['title_bn'] : ($payload['title'] ?? __('mail.notice.subject', [], $locale))),
            'generic' => (string) ($payload['subject'] ?? ''),
            'result_published' => __('results.mail.subject', ['exam' => $this->localized($payload, 'exam_name', $locale), 'name' => $this->localized($payload, 'student_name', $locale)], $locale),
            default => throw new DomainException("Unknown e-mail type [$type].", 'unknown_email_type', 500),
        };
    }

    public function build(EmailLog $log): Mailable
    {
        $payload = $log->payload ?? [];
        $school = $this->school();

        $mailable = match ($log->type) {
            'account_created' => $this->accountCreated($log, $payload, $school),
            'admission_confirmation' => $this->admissionConfirmation($payload, $school),
            'student_absent' => $this->studentAbsent($payload, $school),
            'attendance_summary' => $this->attendanceSummary($log, $payload, $school),
            'notice' => $this->notice($log, $payload, $school),
            'generic' => new GenericMail((string) ($payload['subject'] ?? ''), (string) ($payload['body'] ?? ''), $school),
            'result_published' => $this->resultPublished($log, $payload, $school),
            default => throw new DomainException("Unknown e-mail type [{$log->type}].", 'unknown_email_type', 500),
        };

        return $mailable->locale($log->locale);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function accountCreated(EmailLog $log, array $payload, string $school): AccountCreatedMail
    {
        $user = User::query()->findOrFail((int) $payload['user_id']);
        $token = Password::broker()->createToken($user);
        $url = rtrim((string) config('app.frontend_url'), '/').'/'.$log->locale.'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]);

        $role = SystemRole::tryFrom((string) ($payload['role'] ?? ''));

        return new AccountCreatedMail(
            name: $user->name,
            role: $role === null ? '' : ($log->locale === 'bn' ? $role->labelBn() : $role->labelEn()),
            email: $user->email,
            setPasswordUrl: $url,
            minutes: (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function admissionConfirmation(array $payload, string $school): AdmissionConfirmationMail
    {
        $student = Student::query()->findOrFail((int) $payload['student_id']);
        $enrollment = $student->enrollments()->with(['section', 'schoolClass', 'academicSession'])->latest('id')->first();

        return new AdmissionConfirmationMail(
            studentName: $student->name,
            studentUid: $student->student_uid,
            admissionNo: $student->admission_no,
            className: $enrollment?->schoolClass->name ?? '',
            sectionName: $enrollment?->section->name ?? '',
            rollNo: $enrollment?->roll_no,
            sessionName: $enrollment?->academicSession->name ?? '',
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function studentAbsent(array $payload, string $school): StudentAbsentMail
    {
        $attendance = StudentAttendance::query()->with(['student', 'enrollment.schoolClass', 'enrollment.section'])->findOrFail((int) $payload['student_attendance_id']);

        return new StudentAbsentMail(
            studentName: $attendance->student->name,
            date: $attendance->date->toDateString(),
            className: $attendance->enrollment->schoolClass->name,
            sectionName: $attendance->enrollment->section->name,
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function attendanceSummary(EmailLog $log, array $payload, string $school): AttendanceSummaryMail
    {
        $student = Student::query()->findOrFail((int) $payload['student_id']);
        $month = Carbon::createFromFormat('Y-m', (string) $payload['month']);
        $rows = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->where('scope_key', StudentAttendance::DAILY)
            ->whereBetween('date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->pluck('status')
            ->map(fn (AttendanceStatus $status): string => $status->value)
            ->all();

        $counts = AttendanceCalculator::counts($rows);

        return new AttendanceSummaryMail(
            guardianName: $log->recipient_name ?? '',
            studentName: $student->name,
            month: (string) $payload['month'],
            counts: $counts,
            percentage: AttendanceCalculator::percentage($counts),
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function notice(EmailLog $log, array $payload, string $school): NoticeMail
    {
        $notice = Notice::query()->findOrFail((int) $payload['notice_id']);
        $bn = $log->locale === 'bn';

        return new NoticeMail(
            title: $bn && $notice->title_bn ? $notice->title_bn : $notice->title,
            body: $bn && $notice->body_bn ? $notice->body_bn : $notice->body,
            school: $school,
        );
    }

    /**
     * Nothing is sent once the result has been reopened: the log keeps the reason.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resultPublished(EmailLog $log, array $payload, string $school): ResultPublishedMail
    {
        $result = ExamResult::query()->with(['exam', 'student'])->findOrFail((int) $payload['result_id']);

        if ($result->status !== ResultStatus::Published) {
            throw new DomainException(__('results.not_published'), 'results_not_published');
        }

        $bn = $log->locale === 'bn';

        return new ResultPublishedMail(
            examName: $bn && $result->exam->name_bn ? $result->exam->name_bn : $result->exam->name,
            studentName: $bn && $result->student->name_bn ? $result->student->name_bn : $result->student->name,
            gpa: $result->gpa,
            grade: $result->grade,
            outcome: __('results.outcome.'.$result->result_status->value, [], $log->locale),
            classPosition: $result->class_position,
            loginUrl: rtrim((string) config('app.frontend_url'), '/').'/'.$log->locale.'/login',
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function localized(array $payload, string $key, string $locale): string
    {
        return (string) ($locale === 'bn' && ! empty($payload[$key.'_bn']) ? $payload[$key.'_bn'] : ($payload[$key] ?? ''));
    }

    private function school(): string
    {
        return (string) ($this->settings->get('institution', 'name') ?: config('app.name'));
    }
}
