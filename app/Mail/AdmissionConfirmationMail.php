<?php

namespace App\Mail;

use App\Services\Mail\MailFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Rendered by {@see MailFactory}; sent from the queued SendLoggedEmail job (never queued itself).
 */
class AdmissionConfirmationMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $studentName,
        public readonly string $studentUid,
        public readonly string $admissionNo,
        public readonly string $className,
        public readonly string $sectionName,
        public readonly ?int $rollNo,
        public readonly string $sessionName,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.admission_confirmation.subject', ['school' => $this->school]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.admission-confirmation');
    }
}
