<?php

namespace App\Models;

use App\Enums\LiveClassPlatform;
use App\Enums\LiveClassStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $school_class_id
 * @property int|null $section_id
 * @property int $subject_id
 * @property int $teacher_id
 * @property string $title
 * @property string|null $description
 * @property Carbon $scheduled_at
 * @property int|null $duration_minutes
 * @property LiveClassPlatform $platform
 * @property string $meeting_url
 * @property string|null $meeting_password
 * @property LiveClassStatus $status
 * @property-read SchoolClass $schoolClass
 * @property-read Section|null $section
 * @property-read Subject $subject
 * @property-read Teacher $teacher
 */
#[Fillable(['academic_session_id', 'school_class_id', 'section_id', 'subject_id', 'teacher_id', 'title', 'description', 'scheduled_at', 'duration_minutes', 'platform', 'meeting_url', 'meeting_password', 'status', 'created_by'])]
class LiveClass extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
            'platform' => LiveClassPlatform::class,
            'meeting_password' => 'encrypted',
            'status' => LiveClassStatus::class,
        ];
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
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
