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
class StudentAbsentMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $studentName,
        public readonly string $date,
        public readonly string $className,
        public readonly string $sectionName,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.student_absent.subject', ['name' => $this->studentName, 'date' => $this->date]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.student-absent');
    }
}
