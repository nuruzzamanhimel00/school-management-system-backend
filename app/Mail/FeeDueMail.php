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
class FeeDueMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $studentName,
        public readonly string $due,
        public readonly string $overdue,
        public readonly string $oldestDueDate,
        public readonly string $loginUrl,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('fees.mail.due.subject', ['name' => $this->studentName]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.fee-due');
    }
}
