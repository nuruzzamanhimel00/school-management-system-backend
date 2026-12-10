<?php

namespace App\Models;

use App\Enums\OnlineExamStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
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
 * @property string $title
 * @property string|null $instructions
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int $duration_minutes
 * @property string $total_marks
 * @property string $pass_marks
 * @property bool $randomize_questions
 * @property bool $show_result
 * @property OnlineExamStatus $status
 * @property int|null $created_by
 * @property int|null $questions_count
 * @property int|null $attempts_count
 * @property-read AcademicSession $academicSession
 * @property-read SchoolClass $schoolClass
 * @property-read Subject $subject
 * @property-read User|null $creator
 * @property-read Collection<int, Section> $sections
 * @property-read Collection<int, OnlineExamQuestion> $examQuestions
 */
#[Fillable(['academic_session_id', 'school_class_id', 'subject_id', 'title', 'instructions', 'starts_at', 'ends_at', 'duration_minutes', 'total_marks', 'pass_marks', 'randomize_questions', 'show_result', 'status', 'created_by'])]
class OnlineExam extends Model
{
    use SoftDeletes;

    /** Seconds after the deadline in which answers are still accepted (slow networks). */
    public const GRACE_SECONDS = 30;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'duration_minutes' => 'integer',
            'total_marks' => 'decimal:2',
            'pass_marks' => 'decimal:2',
            'randomize_questions' => 'boolean',
            'show_result' => 'boolean',
            'status' => OnlineExamStatus::class,
        ];
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * No rows = the whole class.
     *
     * @return BelongsToMany<Section, $this>
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'online_exam_sections');
    }

    /**
     * @return HasMany<OnlineExamQuestion, $this>
     */
    public function examQuestions(): HasMany
    {
        return $this->hasMany(OnlineExamQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<OnlineExamAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(OnlineExamAttempt::class);
    }

    /** "upcoming", "open" or "closed" as a student sees it. */
    public function state(): string
    {
        if ($this->status === OnlineExamStatus::Closed || $this->ends_at->lte(now())) {
            return 'closed';
        }

        return $this->starts_at->gt(now()) ? 'upcoming' : 'open';
    }

    /** Correct answers may be shown only once nobody can still be answering. */
    public function answersRevealed(): bool
    {
        return $this->show_result && $this->ends_at->copy()->addSeconds(self::GRACE_SECONDS)->lte(now());
    }
}
