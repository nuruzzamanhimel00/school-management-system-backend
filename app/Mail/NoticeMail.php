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
class NoticeMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notice');
    }
}
