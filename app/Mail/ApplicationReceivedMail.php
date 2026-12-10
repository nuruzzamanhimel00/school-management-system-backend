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
class ApplicationReceivedMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $applicationNo,
        public readonly string $trackingCode,
        public readonly string $className,
        public readonly string $circularTitle,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('website.mail.application.subject', ['school' => $this->school]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.application-received');
    }
}
