<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $teacher_id
 * @property Carbon $date
 * @property AttendanceStatus $status
 * @property string|null $check_in_at HH:MM:SS
 * @property string|null $check_out_at HH:MM:SS
 * @property int $late_minutes
 * @property int $early_leave_minutes
 * @property string|null $remarks
 * @property int|null $marked_by
 * @property-read Teacher $teacher
 */
#[Fillable(['teacher_id', 'date', 'status', 'check_in_at', 'check_out_at', 'late_minutes', 'early_leave_minutes', 'remarks', 'marked_by'])]
class TeacherAttendance extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date', 'status' => AttendanceStatus::class, 'late_minutes' => 'integer', 'early_leave_minutes' => 'integer'];
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }
}
