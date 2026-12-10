<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $school_class_id
 * @property int $subject_id
 * @property Carbon|null $exam_date
 * @property string|null $start_time
 * @property int|null $duration_minutes
 * @property int|null $classroom_id
 * @property string $total_marks
 * @property string $pass_marks
 * @property string $written_max
 * @property string $mcq_max
 * @property string $practical_max
 * @property string $viva_max
 * @property string $assignment_max
 * @property string $attendance_max
 * @property-read Exam $exam
 * @property-read SchoolClass $schoolClass
 * @property-read Subject $subject
 * @property-read Classroom|null $classroom
 */
#[Fillable(['exam_id', 'school_class_id', 'subject_id', 'exam_date', 'start_time', 'duration_minutes', 'classroom_id', 'total_marks', 'pass_marks', 'written_max', 'mcq_max', 'practical_max', 'viva_max', 'assignment_max', 'attendance_max'])]
class ExamSubject extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'duration_minutes' => 'integer',
            'total_marks' => 'decimal:2',
            'pass_marks' => 'decimal:2',
            'written_max' => 'decimal:2',
            'mcq_max' => 'decimal:2',
            'practical_max' => 'decimal:2',
            'viva_max' => 'decimal:2',
            'assignment_max' => 'decimal:2',
            'attendance_max' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Exam, $this>
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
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
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return HasMany<ExamMark, $this>
     */
    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }
}
