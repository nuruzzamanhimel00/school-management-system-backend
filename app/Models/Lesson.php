<?php

namespace App\Models;

use App\Enums\LessonStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $school_class_id
 * @property int $subject_id
 * @property int $teacher_id
 * @property int|null $chapter_id
 * @property int|null $topic_id
 * @property string $title
 * @property string|null $description
 * @property Carbon|null $publish_at
 * @property LessonStatus $status
 * @property Carbon|null $created_at
 * @property-read SchoolClass $schoolClass
 * @property-read Subject $subject
 * @property-read Teacher $teacher
 * @property-read Chapter|null $chapter
 * @property-read Topic|null $topic
 */
#[Fillable(['academic_session_id', 'school_class_id', 'subject_id', 'teacher_id', 'chapter_id', 'topic_id', 'title', 'description', 'publish_at', 'status', 'created_by'])]
class Lesson extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'academic_session_id' => 'integer', 'school_class_id' => 'integer', 'subject_id' => 'integer', 'teacher_id' => 'integer',
            'chapter_id' => 'integer', 'topic_id' => 'integer', 'publish_at' => 'datetime', 'status' => LessonStatus::class,
        ];
    }

    /**
     * draft | scheduled | published | archived
     */
    public function state(): string
    {
        if ($this->status === LessonStatus::Published && $this->publish_at !== null && $this->publish_at->isFuture()) {
            return 'scheduled';
        }

        return $this->status->value;
    }

    /**
     * What a student of this enrollment may see: published (and due) lessons of their session and class that are
     * open to the whole class or to their section. Without an enrollment nothing is visible.
     *
     * @param  Builder<Lesson>  $query
     */
    public function scopeVisibleTo(Builder $query, ?StudentEnrollment $enrollment): void
    {
        if ($enrollment === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('status', LessonStatus::Published->value)
            ->where(fn (Builder $q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->where('academic_session_id', $enrollment->academic_session_id)
            ->where('school_class_id', $enrollment->school_class_id)
            ->where(fn (Builder $q) => $q->whereDoesntHave('sections')->orWhereHas('sections', fn (Builder $s) => $s->where('sections.id', $enrollment->section_id)));
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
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
     * @return BelongsTo<Chapter, $this>
     */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    /**
     * @return BelongsTo<Topic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /**
     * Empty = the whole class.
     *
     * @return BelongsToMany<Section, $this>
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'lesson_sections');
    }

    /**
     * @return HasMany<LessonMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(LessonMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<LessonCompletion, $this>
     */
    public function completions(): HasMany
    {
        return $this->hasMany(LessonCompletion::class);
    }
}
