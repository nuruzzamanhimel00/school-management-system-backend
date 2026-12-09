<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $class_routine_id
 * @property Carbon $date
 * @property int $substitute_teacher_id
 * @property string|null $reason
 * @property int|null $created_by
 */
#[Fillable(['class_routine_id', 'date', 'substitute_teacher_id', 'reason', 'created_by'])]
class RoutineSubstitution extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * @return BelongsTo<ClassRoutine, $this>
     */
    public function routine(): BelongsTo
    {
        return $this->belongsTo(ClassRoutine::class, 'class_routine_id');
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'substitute_teacher_id')->withTrashed();
    }
}
