<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property bool $is_default
 * @property string $optional_subject_threshold_point
 * @property bool $is_active
 */
#[Fillable(['name', 'is_default', 'optional_subject_threshold_point', 'is_active'])]
class GradeScale extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'optional_subject_threshold_point' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<GradeRange, $this>
     */
    public function ranges(): HasMany
    {
        return $this->hasMany(GradeRange::class)->orderByDesc('min_percent');
    }
}
