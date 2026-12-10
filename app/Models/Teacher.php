<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\TeacherType;
use App\Models\Concerns\HasImage;
use Database\Factories\TeacherFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * @property int $id
 * @property int $user_id
 * @property string $employee_id
 * @property string|null $name_bn
 * @property string|null $father_name
 * @property string|null $mother_name
 * @property Carbon|null $date_of_birth
 * @property Gender $gender
 * @property string|null $blood_group
 * @property string|null $religion
 * @property string $phone
 * @property string|null $nid
 * @property string|null $present_address
 * @property string|null $permanent_address
 * @property Carbon $joining_date
 * @property string $designation
 * @property int|null $department_id
 * @property TeacherType $teacher_type
 * @property EmploymentStatus $employment_status
 * @property-read User $user
 */
#[Fillable([
    'user_id', 'employee_id', 'name_bn', 'father_name', 'mother_name', 'date_of_birth', 'gender', 'blood_group',
    'religion', 'phone', 'nid', 'present_address', 'permanent_address', 'joining_date', 'designation',
    'department_id', 'teacher_type', 'employment_status',
])]
class Teacher extends Model implements HasMedia
{
    /** @use HasFactory<TeacherFactory> */
    use HasFactory, HasImage, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'gender' => Gender::class,
            'teacher_type' => TeacherType::class,
            'employment_status' => EmploymentStatus::class,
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
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<TeacherQualification, $this>
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(TeacherQualification::class)->orderBy('passing_year');
    }

    /**
     * @return HasMany<TeacherExperience, $this>
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(TeacherExperience::class)->orderBy('from_date');
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * @return HasMany<ClassTeacherAssignment, $this>
     */
    public function classAssignments(): HasMany
    {
        return $this->hasMany(ClassTeacherAssignment::class);
    }

    /**
     * @return HasMany<TeacherSubjectAssignment, $this>
     */
    public function subjectAssignments(): HasMany
    {
        return $this->hasMany(TeacherSubjectAssignment::class);
    }

    /**
     * @return HasMany<ClassRoutine, $this>
     */
    public function routines(): HasMany
    {
        return $this->hasMany(ClassRoutine::class);
    }
}
