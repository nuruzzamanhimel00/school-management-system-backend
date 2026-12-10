<?php

namespace App\Services\Mail;

use App\Enums\EmailStatus;
use App\Exceptions\DomainException;
use App\Jobs\SendLoggedEmail;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Every system e-mail goes through here: a log row is written first, then a queued job sends it, so the
 * admin can see the status, the error and retry (spec §14 "Email Queue Management").
 */
class EmailService
{
    public function __construct(
        private readonly MailFactory $factory,
        private readonly ActivityLogger $logger,
        private readonly SettingsMailer $mailer,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  scalars/ids the {@see MailFactory} needs to rebuild the message
     */
    public function queue(
        string $type,
        string $email,
        ?string $name,
        string $locale,
        array $payload,
        ?Model $related = null,
        ?int $userId = null,
    ): EmailLog {
        $locale = in_array($locale, ['en', 'bn'], true) ? $locale : 'en';

        $log = EmailLog::query()->create([
            'type' => $type,
            'user_id' => $userId,
            'recipient_email' => $email,
            'recipient_name' => $name,
            'locale' => $locale,
            'subject' => $this->factory->subject($type, $payload, $locale),
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'payload' => $payload,
            'status' => EmailStatus::Queued,
            'queued_at' => now(),
        ]);

        SendLoggedEmail::dispatch($log->id)->afterCommit();

        return $log;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function queueToUser(string $type, User $user, array $payload, ?Model $related = null): EmailLog
    {
        return $this->queue($type, $user->email, $user->name, $user->locale, $payload, $related, $user->id);
    }

    /**
     * Build and send the message for a log row. Called by the queued job; errors are stored and re-thrown
     * so the queue retries.
     */
    public function deliver(EmailLog $log): void
    {
        $log->forceFill(['attempts' => $log->attempts + 1])->save();

        try {
            $mailable = $this->factory->build($log);
            Mail::mailer($this->mailer->name())->to([['email' => $log->recipient_email, 'name' => $log->recipient_name]])->locale($log->locale)->send($mailable);
        } catch (Throwable $exception) {
            $log->forceFill(['error' => mb_substr($exception->getMessage(), 0, 1000)])->save();

            throw $exception;
        }

        $log->forceFill(['status' => EmailStatus::Sent, 'sent_at' => now(), 'error' => null])->save();
    }

    /**
     * Put a failed (or stuck) message back on the queue.
     */
    public function retry(EmailLog $log): EmailLog
    {
        if ($log->status === EmailStatus::Sent) {
            throw new DomainException(__('messages.email_already_sent'), 'email_already_sent');
        }

        $log->forceFill(['status' => EmailStatus::Queued, 'error' => null, 'attempts' => 0, 'queued_at' => now()])->save();
        SendLoggedEmail::dispatch($log->id)->afterCommit();

        $this->logger->log('communication', 'email_retried', null, "Retried e-mail #{$log->id}", ['email_log_id' => $log->id]);

        return $log->refresh();
    }

    /**
     * True when this type of message was already queued for the related record and recipient (dedupe for
     * "once per day" mails such as the absent notice).
     */
    public function exists(string $type, Model $related, string $email): bool
    {
        return EmailLog::query()
            ->where('type', $type)
            ->where('related_type', $related->getMorphClass())
            ->where('related_id', $related->getKey())
            ->where('recipient_email', $email)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, EmailLog>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = EmailLog::query();

        foreach (['status', 'type'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        if ($search !== null && $search !== '') {
            $query->where(fn ($q) => $q->where('recipient_email', 'like', "%$search%")->orWhere('recipient_name', 'like', "%$search%")->orWhere('subject', 'like', "%$search%"));
        }

        return $query->latest('id')->paginate($perPage);
    }
}
