<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $teacher_id
 * @property string $basic_salary
 * @property string $house_rent
 * @property string $medical_allowance
 * @property string $other_allowance
 * @property Carbon $effective_from
 * @property bool $is_active
 * @property-read Teacher $teacher
 */
#[Fillable(['teacher_id', 'basic_salary', 'house_rent', 'medical_allowance', 'other_allowance', 'effective_from', 'is_active'])]
class SalaryStructure extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'basic_salary' => 'decimal:2', 'house_rent' => 'decimal:2', 'medical_allowance' => 'decimal:2',
            'other_allowance' => 'decimal:2', 'effective_from' => 'date', 'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }
}
