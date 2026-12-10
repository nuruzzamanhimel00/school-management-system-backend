<?php

namespace App\Models;

use App\Enums\ExamStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $exam_type_id
 * @property string $name
 * @property string|null $name_bn
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property ExamStatus $status
 * @property int|null $created_by
 * @property-read AcademicSession $academicSession
 * @property-read ExamType $examType
 */
#[Fillable(['academic_session_id', 'exam_type_id', 'name', 'name_bn', 'start_date', 'end_date', 'status', 'created_by'])]
class Exam extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => ExamStatus::class,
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
     * @return BelongsTo<ExamType, $this>
     */
    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    /**
     * @return BelongsToMany<SchoolClass, $this>
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'exam_classes');
    }

    /**
     * @return HasMany<ExamSubject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(ExamSubject::class);
    }

    /**
     * @return HasMany<ExamMark, $this>
     */
    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }

    /**
     * @return HasMany<ExamResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    /**
     * @return HasMany<ExamSeatPlan, $this>
     */
    public function seatPlans(): HasMany
    {
        return $this->hasMany(ExamSeatPlan::class);
    }

    /**
     * @return HasMany<ExamInvigilator, $this>
     */
    public function invigilators(): HasMany
    {
        return $this->hasMany(ExamInvigilator::class);
    }
}
