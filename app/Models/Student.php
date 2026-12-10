<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Concerns\HasImage;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $admission_no
 * @property string $student_uid
 * @property string|null $registration_no
 * @property string $name
 * @property string|null $name_bn
 * @property Carbon $date_of_birth
 * @property Gender $gender
 * @property string|null $blood_group
 * @property string|null $religion
 * @property string|null $birth_registration_no
 * @property string $nationality
 * @property string|null $father_name
 * @property string|null $father_phone
 * @property string|null $mother_name
 * @property string|null $mother_phone
 * @property string $present_address
 * @property string $permanent_address
 * @property string $emergency_contact_name
 * @property string $emergency_contact_phone
 * @property string|null $previous_school
 * @property string|null $previous_class
 * @property string|null $previous_result
 * @property Carbon $admission_date
 * @property StudentStatus $status
 * @property int|null $admission_application_id
 * @property-read User|null $user
 * @property GuardianStudent $pivot set when loaded through Guardian::students()
 */
#[Fillable([
    'user_id', 'admission_no', 'student_uid', 'registration_no', 'name', 'name_bn', 'date_of_birth', 'gender', 'blood_group',
    'religion', 'birth_registration_no', 'nationality', 'father_name', 'father_phone', 'mother_name', 'mother_phone',
    'present_address', 'permanent_address', 'emergency_contact_name', 'emergency_contact_phone', 'previous_school',
    'previous_class', 'previous_result', 'admission_date', 'status', 'admission_application_id',
])]
class Student extends Model implements HasMedia
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory, HasImage, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
            'gender' => Gender::class,
            'status' => StudentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return HasMany<StudentEnrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->orderByDesc('academic_session_id');
    }

    /**
     * @return BelongsToMany<Guardian, $this, GuardianStudent>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->using(GuardianStudent::class)
            ->withPivot(['relation', 'is_primary', 'can_receive_email'])
            ->withTimestamps();
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * @return HasMany<StudentTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(StudentTransfer::class)->latest('transfer_date')->latest('id');
    }

    /**
     * @return BelongsTo<AdmissionApplication, $this>
     */
    public function admissionApplication(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class);
    }

    /**
     * The enrollment of the current academic session, if any.
     */
    public function currentEnrollment(): ?StudentEnrollment
    {
        $session = AcademicSession::current();

        if ($session === null) {
            return null;
        }

        return $this->enrollments()->where('academic_session_id', $session->id)->first();
    }
}
