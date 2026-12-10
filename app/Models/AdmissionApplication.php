<?php

namespace App\Models;

use App\Enums\AdmissionSource;
use App\Enums\AdmissionStatus;
use App\Enums\Gender;
use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * @property int $id
 * @property string $application_no
 * @property AdmissionSource $source
 * @property int $academic_session_id
 * @property int $school_class_id
 * @property int|null $academic_group_id
 * @property int|null $shift_id
 * @property string $applicant_name
 * @property string|null $name_bn
 * @property string|null $applicant_email
 * @property Carbon $date_of_birth
 * @property Gender $gender
 * @property string|null $blood_group
 * @property string|null $religion
 * @property string|null $birth_registration_no
 * @property string $father_name
 * @property string|null $father_phone
 * @property string $mother_name
 * @property string|null $mother_phone
 * @property string $guardian_name
 * @property string $guardian_relation
 * @property string $guardian_phone
 * @property string|null $guardian_email
 * @property string|null $guardian_nid
 * @property string|null $guardian_occupation
 * @property string $present_address
 * @property string $permanent_address
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $previous_school
 * @property string|null $previous_class
 * @property string|null $previous_result
 * @property AdmissionStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property int|null $student_id
 * @property-read SchoolClass $schoolClass
 */
#[Fillable([
    'application_no', 'tracking_token', 'source', 'academic_session_id', 'school_class_id', 'academic_group_id', 'shift_id',
    'applicant_name', 'name_bn', 'applicant_email', 'date_of_birth', 'gender', 'blood_group', 'religion', 'birth_registration_no',
    'father_name', 'father_phone', 'mother_name', 'mother_phone', 'guardian_name', 'guardian_relation',
    'guardian_phone', 'guardian_email', 'guardian_nid', 'guardian_occupation', 'present_address', 'permanent_address',
    'emergency_contact_name', 'emergency_contact_phone', 'previous_school', 'previous_class', 'previous_result', 'status',
    'reviewed_by', 'reviewed_at', 'review_note', 'student_id',
])]
class AdmissionApplication extends Model implements HasMedia
{
    use HasImage, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'reviewed_at' => 'datetime',
            'gender' => Gender::class,
            'source' => AdmissionSource::class,
            'status' => AdmissionStatus::class,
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
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
