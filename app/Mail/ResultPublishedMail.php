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
class ResultPublishedMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $examName,
        public readonly string $studentName,
        public readonly string $gpa,
        public readonly string $grade,
        public readonly string $outcome,
        public readonly ?int $classPosition,
        public readonly string $loginUrl,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('results.mail.subject', ['exam' => $this->examName, 'name' => $this->studentName]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.result-published');
    }
}
