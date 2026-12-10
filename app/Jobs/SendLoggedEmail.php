<?php

namespace App\Jobs;

use App\Enums\EmailStatus;
use App\Models\EmailLog;
use App\Services\Mail\EmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sends one e-mail and records the outcome on its `email_logs` row (spec §14: background processing,
 * retry, failed-job management, sending status). Retries 3 times with a growing back-off.
 */
class SendLoggedEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $emailLogId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(EmailService $emails): void
    {
        $log = EmailLog::query()->find($this->emailLogId);

        if ($log === null || $log->status === EmailStatus::Sent) {
            return;
        }

        $emails->deliver($log);
    }

    public function failed(Throwable $exception): void
    {
        EmailLog::query()->whereKey($this->emailLogId)->update([
            'status' => EmailStatus::Failed->value,
            'error' => mb_substr($exception->getMessage(), 0, 1000),
        ]);
    }
}
