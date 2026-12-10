<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $student_enrollment_id
 * @property int $subject_id
 * @property bool $is_optional
 * @property bool $is_fourth_subject
 * @property-read Subject $subject
 */
#[Fillable(['student_enrollment_id', 'subject_id', 'is_optional', 'is_fourth_subject'])]
class EnrollmentSubject extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_optional' => 'boolean', 'is_fourth_subject' => 'boolean'];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
