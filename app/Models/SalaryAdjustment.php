<?php

namespace App\Models;

use App\Enums\SalaryAdjustmentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $teacher_id
 * @property string $month
 * @property SalaryAdjustmentType $type
 * @property string $amount
 * @property string|null $reason
 * @property int|null $created_by
 * @property-read Teacher $teacher
 */
#[Fillable(['teacher_id', 'month', 'type', 'amount', 'reason', 'created_by'])]
class SalaryAdjustment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => SalaryAdjustmentType::class, 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }
}
