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
class ExamScheduleMail extends Mailable
{
    use Queueable;

    /**
     * @param  list<array{date: string, time: string, subject: string, room: string}>  $papers
     */
    public function __construct(
        public readonly string $examName,
        public readonly string $studentName,
        public readonly array $papers,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('exams.mail.subject', ['exam' => $this->examName, 'name' => $this->studentName]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.exam-schedule');
    }
}
