<?php

namespace App\Services\Fees;

use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Mail\EmailService;
use App\Support\SettingsRepository;

/**
 * Payment confirmation and due reminder e-mails: the student (when they have a login) and every guardian
 * who accepts e-mail.
 */
class FeeNotifier
{
    public const PAYMENT = 'payment_confirmation';

    public const DUE = 'fee_due';

    public function __construct(
        private readonly EmailService $emails,
        private readonly SettingsRepository $settings,
    ) {}

    public function paymentApproved(Payment $payment): int
    {
        $student = $payment->student;

        $recipients = $this->recipients($student);

        foreach ($recipients as [$email, $name, $locale, $userId]) {
            $this->emails->queue(self::PAYMENT, $email, $name, $locale, $this->payload($student) + ['payment_id' => $payment->id, 'receipt_no' => $payment->receipt_no], $payment, $userId);
        }

        return count($recipients);
    }

    public function dueReminder(Student $student): int
    {
        $recipients = $this->recipients($student);

        foreach ($recipients as [$email, $name, $locale, $userId]) {
            $this->emails->queue(self::DUE, $email, $name, $locale, $this->payload($student) + ['student_id' => $student->id], $student, $userId);
        }

        return count($recipients);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Student $student): array
    {
        return ['student_name' => $student->name, 'student_name_bn' => $student->name_bn];
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: int|null}> e-mail, name, locale, user id
     */
    private function recipients(Student $student): array
    {
        $student->loadMissing(['user', 'guardians.user']);
        $default = (string) $this->settings->get('general', 'default_locale', 'en');
        $recipients = [];

        if ($student->user !== null && $student->user->email !== '') {
            $recipients[strtolower($student->user->email)] = [$student->user->email, $student->user->name, $student->user->locale ?: $default, $student->user->id];
        }

        foreach ($student->guardians as $guardian) {
            /** @var Guardian $guardian */
            $email = $guardian->email ?: $guardian->user?->email;

            if ($guardian->pivot->can_receive_email && $email !== null && $email !== '') {
                $recipients[strtolower($email)] ??= [$email, $guardian->name, $guardian->user->locale ?? $default, $guardian->user_id];
            }
        }

        return array_values($recipients);
    }
}
