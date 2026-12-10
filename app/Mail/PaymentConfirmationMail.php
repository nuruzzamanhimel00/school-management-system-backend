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
class PaymentConfirmationMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $studentName,
        public readonly string $receiptNo,
        public readonly string $amount,
        public readonly string $paymentDate,
        public readonly string $method,
        public readonly string $due,
        public readonly string $loginUrl,
        public readonly string $school,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('fees.mail.payment.subject', ['receipt' => $this->receiptNo, 'name' => $this->studentName]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.payment-confirmation');
    }
}
