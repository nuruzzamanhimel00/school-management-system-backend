<?php

namespace App\Services\Mail;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ResultStatus;
use App\Enums\SystemRole;
use App\Exceptions\DomainException;
use App\Mail\AccountCreatedMail;
use App\Mail\AdmissionConfirmationMail;
use App\Mail\ApplicationReceivedMail;
use App\Mail\AttendanceSummaryMail;
use App\Mail\CalendarEventMail;
use App\Mail\ExamScheduleMail;
use App\Mail\FeeDueMail;
use App\Mail\GenericMail;
use App\Mail\HolidayMail;
use App\Mail\NoticeMail;
use App\Mail\PaymentConfirmationMail;
use App\Mail\ResultPublishedMail;
use App\Mail\StudentAbsentMail;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionCircular;
use App\Models\CalendarEvent;
use App\Models\EmailLog;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSubject;
use App\Models\FeeInvoice;
use App\Models\Holiday;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Exams\ExamSchedule;
use App\Support\Money;
use App\Support\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Password;

/**
 * Turns an `email_logs` row (type + payload) back into a Mailable. Keeping the payload to ids means a
 * retry always renders fresh data, and nothing sensitive (passwords, tokens) sits in the log.
 */
class MailFactory
{
    public const TYPES = ['account_created', 'admission_confirmation', 'student_absent', 'attendance_summary', 'notice', 'generic', 'result_published', 'payment_confirmation', 'fee_due', 'application_received', 'exam_schedule', 'calendar_event', 'holiday'];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ExamSchedule $examSchedule,
    ) {}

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
            'payment_confirmation' => __('fees.mail.payment.subject', ['receipt' => (string) ($payload['receipt_no'] ?? ''), 'name' => $this->localized($payload, 'student_name', $locale)], $locale),
            'fee_due' => __('fees.mail.due.subject', ['name' => $this->localized($payload, 'student_name', $locale)], $locale),
            'application_received' => __('website.mail.application.subject', ['school' => $school], $locale),
            'exam_schedule' => __('exams.mail.subject', ['exam' => $this->localized($payload, 'exam_name', $locale), 'name' => $this->localized($payload, 'student_name', $locale)], $locale),
            'calendar_event' => __(
                ($payload['action'] ?? 'created') === 'updated' ? 'mail.calendar_event.subject_updated' : 'mail.calendar_event.subject_created',
                ['title' => $this->localized($payload, 'title', $locale), 'school' => $school],
                $locale,
            ),
            'holiday' => __(
                ($payload['action'] ?? 'created') === 'updated' ? 'mail.holiday.subject_updated' : 'mail.holiday.subject_created',
                ['title' => $this->localized($payload, 'title', $locale), 'school' => $school],
                $locale,
            ),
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
            'payment_confirmation' => $this->paymentConfirmation($log, $payload, $school),
            'fee_due' => $this->feeDue($log, $payload, $school),
            'application_received' => $this->applicationReceived($log, $payload, $school),
            'exam_schedule' => $this->examSchedule($log, $payload, $school),
            'calendar_event' => $this->calendarEvent($log, $payload, $school),
            'holiday' => $this->holiday($log, $payload, $school),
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
    private function applicationReceived(EmailLog $log, array $payload, string $school): ApplicationReceivedMail
    {
        $application = AdmissionApplication::query()->with('schoolClass')->findOrFail((int) $payload['application_id']);
        $circular = AdmissionCircular::query()->find((int) ($payload['circular_id'] ?? 0));
        $bangla = $log->locale === 'bn';

        return new ApplicationReceivedMail(
            applicationNo: $application->application_no,
            trackingCode: Crypt::decryptString((string) $payload['code']),
            className: (string) (($bangla ? $application->schoolClass->name_bn : null) ?? $application->schoolClass->name),
            circularTitle: (string) (($bangla ? $circular?->title_bn : null) ?? $circular->title ?? ''),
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
     * @param  array<string, mixed>  $payload
     */
    private function calendarEvent(EmailLog $log, array $payload, string $school): CalendarEventMail
    {
        $event = CalendarEvent::query()->findOrFail((int) $payload['calendar_event_id']);
        $session = AcademicSession::query()->find($event->academic_session_id);
        $bn = $log->locale === 'bn';
        $action = ($payload['action'] ?? 'created') === 'updated' ? 'updated' : 'created';
        $formatDate = static fn (CarbonInterface $date): string => (string) $date->copy()->settings(['locale' => $log->locale])->translatedFormat('d M Y, D');

        return new CalendarEventMail(
            action: $action,
            title: $bn && $event->title_bn ? $event->title_bn : $event->title,
            typeLabel: __('mail.calendar_event.types.'.$event->type->value, [], $log->locale),
            startDate: $formatDate($event->start_date),
            endDate: $event->end_date !== null ? $formatDate($event->end_date) : null,
            description: $event->description,
            sessionName: $session?->name ?? '',
            portalUrl: rtrim((string) config('app.frontend_url'), '/').'/'.$log->locale.'/login',
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function holiday(EmailLog $log, array $payload, string $school): HolidayMail
    {
        $holiday = Holiday::query()->findOrFail((int) $payload['holiday_id']);
        $session = AcademicSession::query()->find($holiday->academic_session_id);
        $bn = $log->locale === 'bn';
        $action = ($payload['action'] ?? 'created') === 'updated' ? 'updated' : 'created';
        $formatDate = static fn (CarbonInterface $date): string => (string) $date->copy()->settings(['locale' => $log->locale])->translatedFormat('d M Y, D');

        return new HolidayMail(
            action: $action,
            title: $bn && $holiday->title_bn ? $holiday->title_bn : $holiday->title,
            typeLabel: __('mail.holiday.types.'.$holiday->type->value, [], $log->locale),
            startDate: $formatDate($holiday->start_date),
            endDate: $formatDate($holiday->end_date),
            days: (int) $holiday->start_date->diffInDays($holiday->end_date) + 1,
            description: $holiday->description,
            sessionName: $session?->name ?? '',
            portalUrl: rtrim((string) config('app.frontend_url'), '/').'/'.$log->locale.'/login',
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
     * The papers are read at send time; nothing is sent once the exam is back in draft or already published.
     *
     * @param  array<string, mixed>  $payload
     */
    private function examSchedule(EmailLog $log, array $payload, string $school): ExamScheduleMail
    {
        $exam = Exam::query()->findOrFail((int) $payload['exam_id']);

        if ($exam->status !== ExamStatus::Scheduled) {
            throw new DomainException(__('exams.schedule_not_open'), 'exam_not_scheduled');
        }

        $enrollment = StudentEnrollment::query()->with(['student', 'subjects'])
            ->where('student_id', (int) $payload['student_id'])
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('status', EnrollmentStatus::Active)
            ->firstOrFail();
        $papers = $this->examSchedule->forEnrollment($this->examSchedule->datedPapers($exam), $enrollment);

        if ($papers->isEmpty()) {
            throw new DomainException(__('exams.schedule_no_dates'), 'exam_no_dates');
        }

        $bn = $log->locale === 'bn';
        $student = $enrollment->student;

        return new ExamScheduleMail(
            examName: $bn && $exam->name_bn ? $exam->name_bn : $exam->name,
            studentName: $bn && $student->name_bn ? $student->name_bn : $student->name,
            papers: array_values($papers->map(fn (ExamSubject $paper): array => [
                'date' => (string) $paper->exam_date?->settings(['locale' => $log->locale])->translatedFormat('d M Y, D'),
                'time' => $paper->start_time === null ? '—' : substr($paper->start_time, 0, 5).($paper->duration_minutes ? ' ('.$paper->duration_minutes.' '.__('exams.mail.minutes', [], $log->locale).')' : ''),
                'subject' => (string) (($bn ? $paper->subject->name_bn : null) ?: $paper->subject->name),
                'room' => $paper->classroom === null ? '—' : ($paper->classroom->room_no ?: $paper->classroom->name),
            ])->all()),
            school: $school,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function paymentConfirmation(EmailLog $log, array $payload, string $school): PaymentConfirmationMail
    {
        $payment = Payment::query()->with('student')->findOrFail((int) $payload['payment_id']);

        if ($payment->status !== PaymentStatus::Approved) {
            throw new DomainException(__('fees.payment_not_approved'), 'payment_not_approved');
        }

        $bn = $log->locale === 'bn';

        return new PaymentConfirmationMail(
            studentName: $bn && $payment->student->name_bn ? $payment->student->name_bn : $payment->student->name,
            receiptNo: (string) $payment->receipt_no,
            amount: $payment->amount,
            paymentDate: $payment->payment_date->toDateString(),
            method: __('fees.method.'.$payment->method->value, [], $log->locale),
            due: $this->feesDue($payment->student_id)['due'],
            loginUrl: rtrim((string) config('app.frontend_url'), '/').'/'.$log->locale.'/login',
            school: $school,
        );
    }

    /**
     * The amounts are read at send time, so nothing is sent once the dues are settled.
     *
     * @param  array<string, mixed>  $payload
     */
    private function feeDue(EmailLog $log, array $payload, string $school): FeeDueMail
    {
        $student = Student::query()->findOrFail((int) $payload['student_id']);
        $dues = $this->feesDue($student->id);

        if (Money::toCents($dues['due']) <= 0) {
            throw new DomainException(__('fees.nothing_due'), 'nothing_due');
        }

        return new FeeDueMail(
            studentName: $log->locale === 'bn' && $student->name_bn ? $student->name_bn : $student->name,
            due: $dues['due'],
            overdue: $dues['overdue'],
            oldestDueDate: $dues['oldest'],
            loginUrl: rtrim((string) config('app.frontend_url'), '/').'/'.$log->locale.'/login',
            school: $school,
        );
    }

    /**
     * @return array{due: string, overdue: string, oldest: string}
     */
    private function feesDue(int $studentId): array
    {
        $open = FeeInvoice::query()->where('student_id', $studentId)
            ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])
            ->orderBy('due_date')->get(['due_date', 'due_total']);
        $today = now()->toDateString();
        $due = 0;
        $overdue = 0;

        foreach ($open as $invoice) {
            $cents = Money::toCents($invoice->due_total);
            $due += $cents;
            $overdue += $invoice->due_date->toDateString() < $today ? $cents : 0;
        }

        return ['due' => Money::fromCents($due), 'overdue' => Money::fromCents($overdue), 'oldest' => $open->first()?->due_date->toDateString() ?? ''];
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
