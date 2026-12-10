<?php

namespace App\Models;

use App\Enums\ResultOutcome;
use App\Enums\ResultStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $student_enrollment_id
 * @property int $student_id
 * @property int $school_class_id
 * @property int $section_id
 * @property int|null $academic_group_id
 * @property int $grade_scale_id
 * @property string $total_marks
 * @property string $gpa
 * @property string $grade
 * @property ResultOutcome $result_status
 * @property int $failed_subject_count
 * @property int|null $class_position
 * @property int|null $section_position
 * @property int|null $group_position
 * @property ResultStatus $status
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $published_at
 * @property-read Exam $exam
 * @property-read StudentEnrollment $enrollment
 * @property-read Student $student
 * @property-read SchoolClass $schoolClass
 * @property-read Section $section
 * @property-read AcademicGroup $group
 * @property-read GradeScale $gradeScale
 */
#[Fillable(['exam_id', 'student_enrollment_id', 'student_id', 'school_class_id', 'section_id', 'academic_group_id', 'grade_scale_id', 'total_marks', 'gpa', 'grade', 'result_status', 'failed_subject_count', 'class_position', 'section_position', 'group_position', 'status', 'approved_by', 'approved_at', 'published_at'])]
class ExamResult extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_marks' => 'decimal:2',
            'gpa' => 'decimal:2',
            'result_status' => ResultOutcome::class,
            'failed_subject_count' => 'integer',
            'class_position' => 'integer',
            'section_position' => 'integer',
            'group_position' => 'integer',
            'status' => ResultStatus::class,
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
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
     * @return BelongsTo<AcademicGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }

    /**
     * @return BelongsTo<GradeScale, $this>
     */
    public function gradeScale(): BelongsTo
    {
        return $this->belongsTo(GradeScale::class);
    }

    /**
     * @return HasMany<ExamResultSubject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(ExamResultSubject::class);
    }
}
