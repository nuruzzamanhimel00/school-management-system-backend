<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $homework_id
 * @property int $student_id
 * @property Carbon $submitted_at
 * @property string|null $body
 * @property bool $is_late
 * @property SubmissionStatus $status
 * @property string|null $marks
 * @property string|null $feedback
 * @property int|null $checked_by
 * @property Carbon|null $checked_at
 */
#[Fillable(['homework_id', 'student_id', 'submitted_at', 'body', 'is_late', 'status', 'marks', 'feedback', 'checked_by', 'checked_at'])]
class HomeworkSubmission extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'homework_id' => 'integer', 'student_id' => 'integer', 'submitted_at' => 'datetime', 'is_late' => 'boolean',
            'status' => SubmissionStatus::class, 'marks' => 'decimal:2', 'checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Homework, $this>
     */
    public function homework(): BelongsTo
    {
        return $this->belongsTo(Homework::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
