<?php

namespace App\Models;

use App\Enums\MarkStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $exam_subject_id
 * @property int $student_enrollment_id
 * @property int $student_id
 * @property string|null $written
 * @property string|null $mcq
 * @property string|null $practical
 * @property string|null $viva
 * @property string|null $assignment
 * @property string|null $attendance
 * @property string $total
 * @property bool $is_absent
 * @property MarkStatus $status
 * @property int|null $entered_by
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property-read Exam $exam
 * @property-read ExamSubject $examSubject
 * @property-read StudentEnrollment $enrollment
 * @property-read Student $student
 */
#[Fillable(['exam_id', 'exam_subject_id', 'student_enrollment_id', 'student_id', 'written', 'mcq', 'practical', 'viva', 'assignment', 'attendance', 'total', 'is_absent', 'status', 'entered_by', 'verified_by', 'verified_at', 'approved_by', 'approved_at'])]
class ExamMark extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'written' => 'decimal:2',
            'mcq' => 'decimal:2',
            'practical' => 'decimal:2',
            'viva' => 'decimal:2',
            'assignment' => 'decimal:2',
            'attendance' => 'decimal:2',
            'total' => 'decimal:2',
            'is_absent' => 'boolean',
            'status' => MarkStatus::class,
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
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
     * @return BelongsTo<ExamSubject, $this>
     */
    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    /**
     * @return BelongsTo<StudentEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
