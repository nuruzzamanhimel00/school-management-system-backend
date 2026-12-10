<?php

namespace App\Services\Results;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Guardian;
use App\Services\Mail\EmailService;
use App\Support\SettingsRepository;

/**
 * "Result published" e-mails: the student (when they have a login) and every guardian who accepts e-mail.
 */
class ResultNotifier
{
    public const TYPE = 'result_published';

    public function __construct(
        private readonly EmailService $emails,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * Queue the e-mails. Call inside the publishing transaction; the jobs are dispatched after commit.
     *
     * @param  array<int, int>  $resultIds
     */
    public function published(Exam $exam, array $resultIds): void
    {
        $default = (string) $this->settings->get('general', 'default_locale', 'en');

        ExamResult::query()->with(['student.user', 'student.guardians.user'])->whereIn('id', $resultIds)
            ->chunkById(200, function ($results) use ($exam, $default): void {
                foreach ($results as $result) {
                    $student = $result->student;
                    $payload = [
                        'result_id' => $result->id,
                        'exam_name' => $exam->name,
                        'exam_name_bn' => $exam->name_bn,
                        'student_name' => $student->name,
                        'student_name_bn' => $student->name_bn,
                    ];
                    $recipients = [];

                    if ($student->user !== null && $student->user->email !== '') {
                        $recipients[strtolower($student->user->email)] = [$student->user->email, $student->user->name, $student->user->locale, $student->user->id];
                    }

                    foreach ($student->guardians as $guardian) {
                        /** @var Guardian $guardian */
                        $email = $guardian->email ?: $guardian->user?->email;

                        if ($guardian->pivot->can_receive_email && $email !== null && $email !== '') {
                            $recipients[strtolower($email)] ??= [$email, $guardian->name, $guardian->user->locale ?? $default, $guardian->user_id];
                        }
                    }

                    foreach ($recipients as [$email, $name, $locale, $userId]) {
                        $this->emails->queue(self::TYPE, $email, $name, (string) $locale, $payload, $result, $userId);
                    }
                }
            });
    }
}
