<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $guardian_id
 * @property int $student_id
 * @property string $relation
 * @property bool $is_primary
 * @property bool $can_receive_email
 */
class GuardianStudent extends Pivot
{
    protected $table = 'guardian_student';

    public $incrementing = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'can_receive_email' => 'boolean'];
    }
}
