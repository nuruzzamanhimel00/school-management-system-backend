<?php

namespace App\Services\Exams;

use App\Enums\EmailStatus;
use App\Enums\ExamStatus;
use App\Exceptions\DomainException;
use App\Models\EmailLog;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Guardian;
use App\Models\Student;
use App\Services\Mail\EmailService;
use App\Support\ActivityLogger;
use App\Support\SettingsRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Exam schedule" e-mails (spec §14): each student of the exam's classes who has a login, and every guardian
 * who accepts e-mail, gets that student's papers.
 */
class ExamScheduleNotifier
{
    public const TYPE = 'exam_schedule';

    public function __construct(
        private readonly EmailService $emails,
        private readonly ExamSchedule $schedule,
        private readonly ExamCandidates $candidates,
        private readonly SettingsRepository $settings,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Queue the schedule. A recipient who already has this version (queued or sent) is skipped, so pressing the
     * button again only reaches people for whom something changed or whose message failed.
     *
     * @return array{queued: int, skipped: int}
     */
    public function send(Exam $exam): array
    {
        $result = DB::transaction(function () use ($exam): array {
            // Two clicks at once must not both find "nothing sent yet".
            $exam = Exam::query()->lockForUpdate()->findOrFail($exam->id);

            if ($exam->status !== ExamStatus::Scheduled) {
                throw new DomainException(__('exams.schedule_not_open'), 'exam_not_scheduled');
            }

            $papers = $this->schedule->datedPapers($exam);

            if ($papers->isEmpty()) {
                throw new DomainException(__('exams.schedule_no_dates'), 'exam_no_dates', 422);
            }

            return $this->queue($exam, $papers);
        });

        $this->logger->log('exams', 'schedule_emailed', $exam, "Queued {$result['queued']} exam schedule e-mails for exam #{$exam->id}");

        return $result;
    }

    /**
     * @param  Collection<int, ExamSubject>  $papers
     * @return array{queued: int, skipped: int}
     */
    private function queue(Exam $exam, Collection $papers): array
    {
        $latest = $this->latestVersions($exam);
        $default = (string) $this->settings->get('general', 'default_locale', 'en');
        $queued = 0;
        $skipped = 0;

        foreach ($exam->classes()->pluck('school_classes.id') as $classId) {
            $enrollments = $this->candidates->enrollments($exam, (int) $classId);
            $enrollments->loadMissing(['student.user', 'student.guardians.user']);

            foreach ($enrollments as $enrollment) {
                $sits = $this->schedule->forEnrollment($papers, $enrollment);

                if ($sits->isEmpty()) {
                    continue;
                }

                $student = $enrollment->student;
                $payload = [
                    'exam_id' => $exam->id,
                    'student_id' => $student->id,
                    'exam_name' => $exam->name,
                    'exam_name_bn' => $exam->name_bn,
                    'student_name' => $student->name,
                    'student_name_bn' => $student->name_bn,
                    'version' => $this->version($sits),
                ];

                foreach ($this->recipients($student, $default) as $key => [$email, $name, $locale, $userId]) {
                    if (($latest[$key.'|'.$student->id] ?? null) === $payload['version']) {
                        $skipped++;

                        continue;
                    }

                    $this->emails->queue(self::TYPE, $email, $name, $locale, $payload, $exam, $userId);
                    $queued++;
                }
            }
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /**
     * @return array<string, array{string, string, string, int|null}> lower-cased address => [email, name, locale, user id]
     */
    private function recipients(Student $student, string $default): array
    {
        $recipients = [];

        if ($student->user !== null && $student->user->email !== '') {
            $recipients[strtolower($student->user->email)] = [$student->user->email, $student->user->name, (string) $student->user->locale, $student->user->id];
        }

        foreach ($student->guardians as $guardian) {
            /** @var Guardian $guardian */
            $email = $guardian->email ?: $guardian->user?->email;

            if ($guardian->pivot->can_receive_email && $email !== null && $email !== '') {
                $recipients[strtolower($email)] ??= [$email, $guardian->name, (string) ($guardian->user->locale ?? $default), $guardian->user_id];
            }
        }

        return $recipients;
    }

    /**
     * Changes when a date, time, length, room or paper of this student changes.
     *
     * @param  Collection<int, ExamSubject>  $papers
     */
    private function version(Collection $papers): string
    {
        return sha1($papers->map(fn (ExamSubject $paper): string => implode('|', [
            $paper->subject_id,
            $paper->exam_date?->format('Y-m-d'),
            $paper->start_time,
            $paper->duration_minutes,
            $paper->classroom_id,
        ]))->implode(';'));
    }

    /**
     * The version of the newest message per recipient and student, unless it failed.
     *
     * @return array<string, string|null> "address|student id" => version
     */
    private function latestVersions(Exam $exam): array
    {
        $versions = [];

        EmailLog::query()
            ->where('type', self::TYPE)
            ->where('related_type', $exam->getMorphClass())
            ->where('related_id', $exam->id)
            ->select(['id', 'recipient_email', 'payload', 'status'])
            ->lazyById(500)
            ->each(function (EmailLog $log) use (&$versions): void {
                $key = strtolower($log->recipient_email).'|'.($log->payload['student_id'] ?? '');
                $versions[$key] = $log->status === EmailStatus::Failed ? null : ($log->payload['version'] ?? null);
            });

        return $versions;
    }
}
