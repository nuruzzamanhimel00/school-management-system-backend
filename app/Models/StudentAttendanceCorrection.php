<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_attendance_id
 * @property string $old_status
 * @property string $new_status
 * @property string $reason
 * @property int|null $corrected_by
 * @property Carbon|null $created_at
 * @property-read User|null $corrector
 */
#[Fillable(['student_attendance_id', 'old_status', 'new_status', 'reason', 'corrected_by', 'created_at'])]
class StudentAttendanceCorrection extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by')->withTrashed();
    }
}
