<?php

namespace App\Models;

use App\Enums\EmailStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type
 * @property int|null $user_id
 * @property string $recipient_email
 * @property string|null $recipient_name
 * @property string $locale
 * @property string|null $subject
 * @property string|null $related_type
 * @property int|null $related_id
 * @property array<string, mixed>|null $payload
 * @property EmailStatus $status
 * @property int $attempts
 * @property string|null $error
 * @property Carbon $queued_at
 * @property Carbon|null $sent_at
 */
#[Fillable(['type', 'user_id', 'recipient_email', 'recipient_name', 'locale', 'subject', 'related_type', 'related_id', 'payload', 'status', 'attempts', 'error', 'queued_at', 'sent_at'])]
class EmailLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => EmailStatus::class, 'payload' => 'array', 'attempts' => 'integer', 'queued_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
