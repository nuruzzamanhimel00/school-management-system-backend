<?php

namespace App\Models;

use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $section_id
 * @property int $period_id
 * @property int $day_of_week
 * @property int $subject_id
 * @property int $teacher_id
 * @property int|null $classroom_id
 * @property bool $is_active
 * @property-read Period $period
 */
#[Fillable(['academic_session_id', 'section_id', 'period_id', 'day_of_week', 'subject_id', 'teacher_id', 'classroom_id', 'is_active'])]
class ClassRoutine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['day_of_week' => 'integer', 'is_active' => 'boolean'];
    }

    public function weekday(): Weekday
    {
        return Weekday::from($this->day_of_week);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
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
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return HasMany<RoutineSubstitution, $this>
     */
    public function substitutions(): HasMany
    {
        return $this->hasMany(RoutineSubstitution::class);
    }

    /**
     * @return HasMany<RoutineCancellation, $this>
     */
    public function cancellations(): HasMany
    {
        return $this->hasMany(RoutineCancellation::class);
    }
}
