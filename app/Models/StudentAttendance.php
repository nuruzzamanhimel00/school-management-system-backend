<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $student_enrollment_id
 * @property int $student_id
 * @property int $school_class_id
 * @property int $section_id
 * @property int|null $subject_id
 * @property Carbon $date
 * @property string $scope_key
 * @property AttendanceStatus $status
 * @property string|null $remarks
 * @property int|null $marked_by
 * @property-read Student $student
 */
#[Fillable(['academic_session_id', 'student_enrollment_id', 'student_id', 'school_class_id', 'section_id', 'subject_id', 'date', 'scope_key', 'status', 'remarks', 'marked_by'])]
class StudentAttendance extends Model
{
    public const DAILY = 'daily';

    public static function scopeKey(?int $subjectId): string
    {
        return $subjectId === null ? self::DAILY : "subject:$subjectId";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date', 'status' => AttendanceStatus::class];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<StudentEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /**
     * @return HasMany<StudentAttendanceCorrection, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(StudentAttendanceCorrection::class)->latest('id');
    }
}
