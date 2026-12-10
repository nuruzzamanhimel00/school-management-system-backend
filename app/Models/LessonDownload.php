<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $lesson_material_id
 * @property int|null $student_id
 * @property int $user_id
 * @property Carbon $downloaded_at
 */
#[Fillable(['lesson_material_id', 'student_id', 'user_id', 'downloaded_at'])]
class LessonDownload extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['downloaded_at' => 'datetime'];
    }
}
