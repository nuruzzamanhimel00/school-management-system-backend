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
class AttendanceSummaryMail extends Mailable
{
    use Queueable;

    /**
     * @param  array<string, int>  $counts  present/absent/late/half_day/leave
     */
    public function __construct(
        public readonly string $guardianName,
        public readonly string $studentName,
        public readonly string $month,
        public readonly array $counts,
        public readonly float $percentage,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.attendance_summary.subject', ['name' => $this->studentName, 'month' => $this->month]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.attendance-summary');
    }
}
