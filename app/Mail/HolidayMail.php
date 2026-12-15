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
class HolidayMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $action,
        public readonly string $title,
        public readonly string $typeLabel,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly int $days,
        public readonly ?string $description,
        public readonly string $sessionName,
        public readonly string $portalUrl,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        $key = $this->action === 'updated' ? 'mail.holiday.subject_updated' : 'mail.holiday.subject_created';

        return new Envelope(subject: __($key, ['title' => $this->title, 'school' => $this->school]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.holiday');
    }
}
