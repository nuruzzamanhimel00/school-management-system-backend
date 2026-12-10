<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $online_exam_id
 * @property int $student_id
 * @property Carbon $started_at
 * @property Carbon $expires_at
 * @property Carbon|null $submitted_at
 * @property list<int> $question_order
 * @property string|null $score
 * @property AttemptStatus $status
 * @property-read OnlineExam $exam
 * @property-read Student $student
 * @property-read Collection<int, OnlineExamAnswer> $answers
 */
#[Fillable(['online_exam_id', 'student_id', 'started_at', 'expires_at', 'submitted_at', 'question_order', 'score', 'status'])]
class OnlineExamAttempt extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'question_order' => 'array',
            'score' => 'decimal:2',
            'status' => AttemptStatus::class,
        ];
    }

    /**
     * @return BelongsTo<OnlineExam, $this>
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(OnlineExam::class, 'online_exam_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return HasMany<OnlineExamAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(OnlineExamAnswer::class, 'attempt_id');
    }

    /** Past the deadline and the grace period: no more answers are accepted. */
    public function isExpired(): bool
    {
        return $this->expires_at->copy()->addSeconds(OnlineExam::GRACE_SECONDS)->lt(now());
    }

    public function secondsLeft(): int
    {
        return max(0, (int) ($this->expires_at->getTimestamp() - now()->getTimestamp()));
    }
}
