<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $teacher_id
 * @property string $organization
 * @property string $designation
 * @property Carbon $from_date
 * @property Carbon|null $to_date
 * @property string|null $description
 */
#[Fillable(['teacher_id', 'organization', 'designation', 'from_date', 'to_date', 'description'])]
class TeacherExperience extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }
}
