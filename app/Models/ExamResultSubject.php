<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $exam_result_id
 * @property int $subject_id
 * @property bool $is_optional
 * @property bool $is_absent
 * @property string $full_marks
 * @property string $total_marks
 * @property string $grade
 * @property string $grade_point
 * @property bool $is_pass
 * @property-read ExamResult $result
 * @property-read Subject $subject
 */
#[Fillable(['exam_result_id', 'subject_id', 'is_optional', 'is_absent', 'full_marks', 'total_marks', 'grade', 'grade_point', 'is_pass'])]
class ExamResultSubject extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_optional' => 'boolean',
            'is_absent' => 'boolean',
            'full_marks' => 'decimal:2',
            'total_marks' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'is_pass' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ExamResult, $this>
     */
    public function result(): BelongsTo
    {
        return $this->belongsTo(ExamResult::class, 'exam_result_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
