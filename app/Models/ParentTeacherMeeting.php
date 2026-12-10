<?php

namespace App\Models;

use App\Enums\MeetingMode;
use App\Enums\MeetingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Without a student the meeting is for every parent; without a teacher, for every teacher.
 *
 * @property int $id
 * @property int $academic_session_id
 * @property string $title
 * @property Carbon $scheduled_at
 * @property Carbon|null $ends_at
 * @property string|null $location
 * @property MeetingMode $mode
 * @property string|null $meeting_url
 * @property string|null $description
 * @property int|null $teacher_id
 * @property int|null $student_id
 * @property int|null $guardian_id
 * @property MeetingStatus $status
 * @property-read Teacher|null $teacher
 * @property-read Student|null $student
 */
#[Fillable([
    'academic_session_id', 'title', 'scheduled_at', 'ends_at', 'location', 'mode', 'meeting_url', 'description',
    'teacher_id', 'student_id', 'guardian_id', 'status', 'created_by',
])]
class ParentTeacherMeeting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'ends_at' => 'datetime', 'mode' => MeetingMode::class, 'status' => MeetingStatus::class];
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
