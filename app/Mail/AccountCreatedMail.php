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
class AccountCreatedMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly string $role,
        public readonly string $email,
        public readonly string $setPasswordUrl,
        public readonly int $minutes,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.account_created.subject', ['school' => $this->school]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.account-created');
    }
}
