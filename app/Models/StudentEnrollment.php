<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $student_id
 * @property int $academic_session_id
 * @property int $school_class_id
 * @property int $section_id
 * @property int|null $academic_group_id
 * @property int|null $shift_id
 * @property int $roll_no
 * @property EnrollmentStatus $status
 * @property int|null $promoted_from_enrollment_id
 * @property-read Student $student
 * @property-read Section $section
 * @property-read SchoolClass $schoolClass
 * @property-read AcademicSession $academicSession
 */
#[Fillable(['student_id', 'academic_session_id', 'school_class_id', 'section_id', 'academic_group_id', 'shift_id', 'roll_no', 'status', 'promoted_from_enrollment_id'])]
class StudentEnrollment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['roll_no' => 'integer', 'status' => EnrollmentStatus::class];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return HasMany<EnrollmentSubject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(EnrollmentSubject::class);
    }
}
