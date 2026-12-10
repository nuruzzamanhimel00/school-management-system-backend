<?php

namespace App\Models;

use App\Enums\LeaveStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $applicant_user_id
 * @property string $applicant_role
 * @property int|null $student_id
 * @property string $leave_type
 * @property Carbon $from_date
 * @property Carbon $to_date
 * @property int $days
 * @property string $reason
 * @property LeaveStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 */
#[Fillable(['applicant_user_id', 'applicant_role', 'student_id', 'leave_type', 'from_date', 'to_date', 'days', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note'])]
class LeaveApplication extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'reviewed_at' => 'datetime', 'status' => LeaveStatus::class, 'days' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id')->withTrashed();
    }

    /**
     * Set for student leave (applied by the student or a guardian).
     *
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
