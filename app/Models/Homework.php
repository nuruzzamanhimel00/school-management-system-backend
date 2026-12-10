<?php

namespace App\Models;

use App\Enums\HomeworkStatus;
use App\Enums\HomeworkType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $school_class_id
 * @property int|null $section_id
 * @property int $subject_id
 * @property int $teacher_id
 * @property HomeworkType $type
 * @property string $title
 * @property string|null $description
 * @property int|null $total_marks
 * @property Carbon $due_at
 * @property bool $allow_late
 * @property Carbon|null $publish_at
 * @property HomeworkStatus $status
 * @property Carbon|null $created_at
 * @property-read SchoolClass $schoolClass
 * @property-read Section|null $section
 * @property-read Subject $subject
 * @property-read Teacher $teacher
 */
#[Fillable(['academic_session_id', 'school_class_id', 'section_id', 'subject_id', 'teacher_id', 'type', 'title', 'description', 'total_marks', 'due_at', 'allow_late', 'publish_at', 'status', 'created_by'])]
class Homework extends Model
{
    use SoftDeletes;

    protected $table = 'homeworks';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'academic_session_id' => 'integer', 'school_class_id' => 'integer', 'section_id' => 'integer', 'subject_id' => 'integer',
            'teacher_id' => 'integer', 'type' => HomeworkType::class, 'total_marks' => 'integer', 'due_at' => 'datetime',
            'allow_late' => 'boolean', 'publish_at' => 'datetime', 'status' => HomeworkStatus::class,
        ];
    }

    /**
     * draft | scheduled | published | closed
     */
    public function state(): string
    {
        if ($this->status === HomeworkStatus::Published && $this->publish_at !== null && $this->publish_at->isFuture()) {
            return 'scheduled';
        }

        return $this->status->value;
    }

    /**
     * Still accepting work: not closed, and not past the due time unless late work is allowed.
     */
    public function acceptsSubmissions(): bool
    {
        return $this->status === HomeworkStatus::Published && ($this->allow_late || $this->due_at->isFuture());
    }

    /**
     * What a student of this enrollment may see: released (published or closed) homework of their session and class,
     * for the whole class or their section. Without an enrollment nothing is visible.
     *
     * @param  Builder<Homework>  $query
     */
    public function scopeVisibleTo(Builder $query, ?StudentEnrollment $enrollment): void
    {
        if ($enrollment === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('status', [HomeworkStatus::Published->value, HomeworkStatus::Closed->value])
            ->where(fn (Builder $q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->where('academic_session_id', $enrollment->academic_session_id)
            ->where('school_class_id', $enrollment->school_class_id)
            ->where(fn (Builder $q) => $q->whereNull('section_id')->orWhere('section_id', $enrollment->section_id));
    }

    /**
     * Visible homework the student still has to act on: not handed in (or returned) and still open.
     *
     * @param  Builder<Homework>  $query
     */
    public function scopePendingFor(Builder $query, int $studentId): void
    {
        $query->where('status', HomeworkStatus::Published->value)
            ->where(fn (Builder $q) => $q->where('allow_late', true)->orWhere('due_at', '>', now()))
            ->whereDoesntHave('submissions', fn (Builder $s) => $s->where('student_id', $studentId)->where('status', '!=', 'returned'));
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }

    /**
     * @return HasMany<HomeworkSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class);
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
