<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A parent–teacher message. A thread is a root message (no parent) plus its replies.
 *
 * @property int $id
 * @property int $sender_user_id
 * @property int $recipient_user_id
 * @property int|null $student_id
 * @property int|null $parent_message_id
 * @property string|null $subject
 * @property string $body
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property-read User $sender
 * @property-read User $recipient
 * @property-read Student|null $student
 * @property-read Collection<int, Message> $replies
 */
#[Fillable(['sender_user_id', 'recipient_user_id', 'student_id', 'parent_message_id', 'subject', 'body', 'read_at'])]
class Message extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_message_id')->orderBy('id');
    }

    /**
     * The other side of the conversation as seen by `$userId`.
     */
    public function counterpart(int $userId): User
    {
        return $this->sender_user_id === $userId ? $this->recipient : $this->sender;
    }
}
