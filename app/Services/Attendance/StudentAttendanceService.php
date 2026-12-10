<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Exceptions\DomainException;
use App\Models\AcademicSession;
use App\Models\ClassSubject;
use App\Models\ClassTeacherAssignment;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentAttendanceCorrection;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherSubjectAssignment;
use App\Models\User;
use App\Services\Mail\EmailService;
use App\Support\ActivityLogger;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Student attendance (spec §8): daily and subject-wise sheets per section, corrections with history,
 * monthly reports/percentages and the guardian e-mails.
 */
class StudentAttendanceService
{
    public function __construct(
        private readonly AttendanceCalendar $calendar,
        private readonly EmailService $emails,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * The roll-ordered sheet of a section for a date (and optionally one subject).
     *
     * @return array<string, mixed>
     */
    public function sheet(Section $section, CarbonInterface $date, ?int $subjectId): array
    {
        $this->assertSubject($section, $subjectId);
        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);

        $enrollments = $this->activeEnrollments($section, $session->id);
        $existing = StudentAttendance::query()
            ->whereIn('student_enrollment_id', $enrollments->pluck('id'))
            ->whereDate('date', $date->toDateString())->where('scope_key', StudentAttendance::scopeKey($subjectId))
            ->get()->keyBy('student_enrollment_id');

        $section->loadMissing(['schoolClass', 'shift']);

        return [
            'date' => $date->toDateString(),
            'section' => ['id' => $section->id, 'name' => $section->name, 'class' => $section->schoolClass->name, 'class_bn' => $section->schoolClass->name_bn],
            'subject_id' => $subjectId,
            'off_day' => $this->calendar->isOffDay($date) ? ($this->calendar->isWeekend($date) ? 'weekend' : 'holiday') : null,
            'future' => $date->isFuture() && ! $date->isToday(),
            'marked' => $existing->count(),
            'rows' => $enrollments->map(function (StudentEnrollment $e) use ($existing): array {
                $row = $existing->get($e->id);

                return [
                    'enrollment_id' => $e->id,
                    'student_id' => $e->student_id,
                    'roll_no' => $e->roll_no,
                    'name' => $e->student->name,
                    'name_bn' => $e->student->name_bn,
                    'student_uid' => $e->student->student_uid,
                    'photo_url' => $e->student->photo_path !== null ? Storage::disk('public')->url($e->student->photo_path) : null,
                    'attendance_id' => $row?->id,
                    'status' => $row?->status->value,
                    'remarks' => $row?->remarks,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Save a sheet. Students that already have a row for this date/scope are updated (a changed status is
     * written to the correction history); students missing from `$entries` are left untouched.
     *
     * @param  list<array{student_enrollment_id: int, status: string, remarks?: string|null}>  $entries
     * @return array{saved: int, created: int, updated: int, absent: int}
     */
    public function mark(Section $section, CarbonInterface $date, ?int $subjectId, array $entries, User $actor): array
    {
        $this->assertSubject($section, $subjectId);
        $session = $this->calendar->assertMarkable($date);
        $scope = StudentAttendance::scopeKey($subjectId);

        $enrollments = $this->activeEnrollments($section, $session->id)->keyBy('id');
        $summary = ['saved' => 0, 'created' => 0, 'updated' => 0, 'absent' => 0];
        /** @var list<StudentAttendance> $newlyAbsent */
        $newlyAbsent = [];

        DB::transaction(function () use ($entries, $enrollments, $section, $date, $subjectId, $scope, $session, $actor, &$summary, &$newlyAbsent): void {
            foreach ($entries as $entry) {
                $enrollment = $enrollments->get((int) $entry['student_enrollment_id'])
                    ?? throw new DomainException(__('messages.attendance_entry_invalid'), 'attendance_entry_invalid', 422);
                $status = AttendanceStatus::from((string) $entry['status']);

                $row = StudentAttendance::query()
                    ->where('student_enrollment_id', $enrollment->id)->whereDate('date', $date->toDateString())->where('scope_key', $scope)->first();

                if ($row === null) {
                    $row = StudentAttendance::query()->create([
                        'academic_session_id' => $session->id,
                        'student_enrollment_id' => $enrollment->id,
                        'student_id' => $enrollment->student_id,
                        'school_class_id' => $section->school_class_id,
                        'section_id' => $section->id,
                        'subject_id' => $subjectId,
                        'date' => $date->toDateString(),
                        'scope_key' => $scope,
                        'status' => $status,
                        'remarks' => $entry['remarks'] ?? null,
                        'marked_by' => $actor->id,
                    ]);
                    $summary['created']++;
                } else {
                    if ($row->status !== $status) {
                        $this->recordCorrection($row, $status, __('messages.attendance_sheet_resubmitted'), $actor);
                    }

                    $row->forceFill(['status' => $status, 'remarks' => $entry['remarks'] ?? null, 'marked_by' => $actor->id])->save();
                    $summary['updated']++;
                }

                $summary['saved']++;

                if ($status === AttendanceStatus::Absent) {
                    $summary['absent']++;
                    $newlyAbsent[] = $row;
                }
            }
        });

        $this->logger->log('attendance', 'marked', $section, "Marked attendance of section {$section->name} for {$date->toDateString()}", $summary + ['subject_id' => $subjectId]);

        foreach ($newlyAbsent as $row) {
            $this->queueAbsentEmails($row);
        }

        return $summary;
    }

    /**
     * Correct a single mark and keep the old value in the history.
     */
    public function correct(StudentAttendance $attendance, AttendanceStatus $status, string $reason, User $actor): StudentAttendance
    {
        DB::transaction(function () use ($attendance, $status, $reason, $actor): void {
            if ($attendance->status !== $status) {
                $this->recordCorrection($attendance, $status, $reason, $actor);
                $attendance->forceFill(['status' => $status])->save();
            }
        });

        $this->logger->log('attendance', 'corrected', $attendance, "Corrected attendance #{$attendance->id} to {$status->value}", ['reason' => $reason]);

        if ($status === AttendanceStatus::Absent) {
            $this->queueAbsentEmails($attendance);
        }

        return $attendance->load('corrections.corrector');
    }

    public function findAttendance(int $id): StudentAttendance
    {
        return StudentAttendance::query()->with(['student', 'corrections.corrector'])->findOrFail($id);
    }

    /**
     * Class-teacher (daily) / subject-teacher (subject-wise) check for the teacher panel.
     */
    public function assertTeacherMay(Teacher $teacher, Section $section, ?int $subjectId): void
    {
        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);

        $allowed = $subjectId === null
            ? ClassTeacherAssignment::query()->where('academic_session_id', $session->id)->where('section_id', $section->id)->where('teacher_id', $teacher->id)->exists()
            : TeacherSubjectAssignment::query()->where('academic_session_id', $session->id)->where('section_id', $section->id)->where('subject_id', $subjectId)->where('teacher_id', $teacher->id)->exists();

        if (! $allowed) {
            throw new DomainException(__('messages.attendance_not_your_section'), 'attendance_not_your_section', 403);
        }
    }

    /**
     * Monthly register of a section: per student the status of each day that was marked, plus counts and %.
     *
     * @return array<string, mixed>
     */
    public function monthly(Section $section, string $month, ?int $subjectId): array
    {
        $this->assertSubject($section, $subjectId);
        [$from, $to] = $this->monthRange($month);
        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);

        $enrollments = StudentEnrollment::query()->with('student')
            ->where('academic_session_id', $session->id)->where('section_id', $section->id)
            ->orderBy('roll_no')->get();

        $rows = StudentAttendance::query()
            ->whereIn('student_enrollment_id', $enrollments->pluck('id'))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('scope_key', StudentAttendance::scopeKey($subjectId))
            ->get();

        $days = $rows->map(fn (StudentAttendance $r): string => $r->date->toDateString())->unique()->sort()->values();
        $byEnrollment = $rows->groupBy('student_enrollment_id');
        $all = [];

        $students = $enrollments->map(function (StudentEnrollment $e) use ($byEnrollment, &$all): array {
            $mine = $byEnrollment->get($e->id, collect());
            $statuses = $mine->map(fn (StudentAttendance $r): string => $r->status->value);
            $counts = AttendanceCalculator::counts($statuses);

            foreach ($statuses as $status) {
                $all[] = $status;
            }

            return [
                'student_id' => $e->student_id,
                'enrollment_id' => $e->id,
                'roll_no' => $e->roll_no,
                'name' => $e->student->name,
                'name_bn' => $e->student->name_bn,
                'student_uid' => $e->student->student_uid,
                'by_date' => $mine->mapWithKeys(fn (StudentAttendance $r): array => [$r->date->toDateString() => $r->status->value])->all(),
                'counts' => $counts,
                'percentage' => AttendanceCalculator::percentage($counts),
            ];
        })->values()->all();

        $totals = AttendanceCalculator::counts($all);

        return [
            'month' => $month,
            'section_id' => $section->id,
            'subject_id' => $subjectId,
            'days' => $days->all(),
            'students' => $students,
            'totals' => $totals,
            'percentage' => AttendanceCalculator::percentage($totals),
        ];
    }

    /**
     * One student's month (parent / student panels): every marked day plus counts and percentage.
     *
     * @return array<string, mixed>
     */
    public function studentMonth(Student $student, string $month): array
    {
        [$from, $to] = $this->monthRange($month);

        $rows = StudentAttendance::query()
            ->where('student_id', $student->id)->where('scope_key', StudentAttendance::DAILY)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')->get();

        $counts = AttendanceCalculator::counts($rows->map(fn (StudentAttendance $r): string => $r->status->value));

        return [
            'month' => $month,
            'days' => $rows->map(fn (StudentAttendance $r): array => ['date' => $r->date->toDateString(), 'status' => $r->status->value, 'remarks' => $r->remarks])->all(),
            'counts' => $counts,
            'percentage' => AttendanceCalculator::percentage($counts),
        ];
    }

    /**
     * Today's daily status of a student (dashboard cards); null when not marked.
     */
    public function statusOn(Student $student, CarbonInterface $date): ?string
    {
        return StudentAttendance::query()->where('student_id', $student->id)->where('scope_key', StudentAttendance::DAILY)
            ->whereDate('date', $date->toDateString())->first()?->status->value;
    }

    /**
     * Queue the monthly attendance e-mail to the guardians of every student in a section.
     *
     * @return int number of e-mails queued
     */
    public function emailMonthly(Section $section, string $month): int
    {
        $this->monthRange($month);
        $session = AcademicSession::current() ?? throw new DomainException(__('messages.no_current_session'), 'no_current_session', 422);
        $queued = 0;

        $enrollments = StudentEnrollment::query()->with(['student.guardians.user'])
            ->where('academic_session_id', $session->id)->where('section_id', $section->id)
            ->where('status', EnrollmentStatus::Active->value)->orderBy('roll_no')->get();

        foreach ($enrollments as $enrollment) {
            foreach ($enrollment->student->guardians as $guardian) {
                if ($guardian->email === null || ! $guardian->pivot->can_receive_email) {
                    continue;
                }

                $this->emails->queue(
                    'attendance_summary', $guardian->email, $guardian->name, $guardian->user->locale ?? 'en',
                    ['student_id' => $enrollment->student_id, 'student_name' => $enrollment->student->name, 'month' => $month],
                    $enrollment->student,
                );
                $queued++;
            }
        }

        $this->logger->log('attendance', 'summary_emailed', $section, "Queued {$queued} attendance summary e-mails for $month");

        return $queued;
    }

    /**
     * The absent e-mail goes out once per attendance record and guardian, only for daily attendance.
     */
    private function queueAbsentEmails(StudentAttendance $attendance): void
    {
        if ($attendance->scope_key !== StudentAttendance::DAILY) {
            return;
        }

        $student = Student::query()->with('guardians.user')->find($attendance->student_id);

        if ($student === null) {
            return;
        }

        foreach ($student->guardians as $guardian) {
            if ($guardian->email === null || ! $guardian->pivot->can_receive_email || $this->emails->exists('student_absent', $attendance, $guardian->email)) {
                continue;
            }

            $this->emails->queue(
                'student_absent', $guardian->email, $guardian->name, $guardian->user->locale ?? 'en',
                ['student_attendance_id' => $attendance->id, 'student_name' => $student->name, 'date' => $attendance->date->toDateString()],
                $attendance,
            );
        }
    }

    private function recordCorrection(StudentAttendance $attendance, AttendanceStatus $new, string $reason, User $actor): void
    {
        StudentAttendanceCorrection::query()->create([
            'student_attendance_id' => $attendance->id,
            'old_status' => $attendance->status->value,
            'new_status' => $new->value,
            'reason' => $reason,
            'corrected_by' => $actor->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @return Collection<int, StudentEnrollment>
     */
    private function activeEnrollments(Section $section, int $sessionId): Collection
    {
        return StudentEnrollment::query()->with('student')
            ->where('academic_session_id', $sessionId)->where('section_id', $section->id)
            ->where('status', EnrollmentStatus::Active->value)->orderBy('roll_no')->get();
    }

    private function assertSubject(Section $section, ?int $subjectId): void
    {
        if ($subjectId !== null && ClassSubject::query()->where('school_class_id', $section->school_class_id)->where('subject_id', $subjectId)->doesntExist()) {
            throw new DomainException(__('messages.subject_not_in_class'), 'subject_not_in_class', 422);
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function monthRange(string $month): array
    {
        try {
            $start = Carbon::createFromFormat('!Y-m', $month);
        } catch (InvalidFormatException) {
            $start = null;
        }

        if ($start === null) {
            throw new DomainException(__('validation.date_format', ['attribute' => 'month', 'format' => 'Y-m']), 'invalid_month', 422);
        }

        return [$start->copy()->startOfMonth(), $start->copy()->endOfMonth()];
    }
}
