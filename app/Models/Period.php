<?php

namespace App\Models;

use Database\Factories\PeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $shift_id
 * @property string $name
 * @property string $start_time
 * @property string $end_time
 * @property int $sort_order
 * @property bool $is_break
 */
#[Fillable(['shift_id', 'name', 'start_time', 'end_time', 'sort_order', 'is_break'])]
class Period extends Model
{
    /** @use HasFactory<PeriodFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_break' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * Whether this period's clock time overlaps another's (periods of different shifts may overlap).
     */
    public function overlaps(self $other): bool
    {
        return $this->start_time < $other->end_time && $other->start_time < $this->end_time;
    }
}
