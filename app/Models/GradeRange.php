<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $grade_scale_id
 * @property string $grade
 * @property string $min_percent
 * @property string $max_percent
 * @property string $grade_point
 * @property string|null $remark
 * @property-read GradeScale $scale
 */
#[Fillable(['grade_scale_id', 'grade', 'min_percent', 'max_percent', 'grade_point', 'remark'])]
class GradeRange extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_percent' => 'decimal:2',
            'max_percent' => 'decimal:2',
            'grade_point' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<GradeScale, $this>
     */
    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradeScale::class, 'grade_scale_id');
    }
}
