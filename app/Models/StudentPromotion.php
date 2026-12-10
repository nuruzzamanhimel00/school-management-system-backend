<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $from_enrollment_id
 * @property int|null $to_enrollment_id
 * @property string $outcome
 * @property int|null $promoted_by
 * @property Carbon $promoted_at
 * @property string|null $remarks
 */
#[Fillable(['student_id', 'from_enrollment_id', 'to_enrollment_id', 'outcome', 'promoted_by', 'promoted_at', 'remarks'])]
class StudentPromotion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['promoted_at' => 'datetime'];
    }
}
