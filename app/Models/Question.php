<?php

namespace App\Models;

use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int|null $question_category_id
 * @property int $subject_id
 * @property int $school_class_id
 * @property QuestionType $type
 * @property string $body
 * @property string $marks
 * @property QuestionDifficulty $difficulty
 * @property string|null $explanation
 * @property bool $is_active
 * @property int|null $created_by
 * @property-read QuestionCategory|null $category
 * @property-read Subject $subject
 * @property-read SchoolClass $schoolClass
 * @property-read User|null $creator
 * @property-read Collection<int, QuestionOption> $options
 */
#[Fillable(['question_category_id', 'subject_id', 'school_class_id', 'type', 'body', 'marks', 'difficulty', 'explanation', 'is_active', 'created_by'])]
class Question extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'marks' => 'decimal:2',
            'difficulty' => QuestionDifficulty::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<QuestionCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(QuestionCategory::class, 'question_category_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<QuestionOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<OnlineExamQuestion, $this>
     */
    public function examUses(): HasMany
    {
        return $this->hasMany(OnlineExamQuestion::class);
    }

    /** Has any student attempted an exam that holds this question? Its type, marks and options are then frozen. */
    public function isAttempted(): bool
    {
        return OnlineExamAttempt::query()
            ->whereIn('online_exam_id', OnlineExamQuestion::query()->select('online_exam_id')->where('question_id', $this->id))
            ->exists();
    }
}
