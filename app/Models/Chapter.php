<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $school_class_id
 * @property int $subject_id
 * @property string $title
 * @property int $sort_order
 */
#[Fillable(['school_class_id', 'subject_id', 'title', 'sort_order'])]
class Chapter extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['school_class_id' => 'integer', 'subject_id' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * @return HasMany<Topic, $this>
     */
    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Lesson, $this>
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }
}
