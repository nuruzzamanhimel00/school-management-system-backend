<?php

namespace App\Models;

use App\Enums\FineCalc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $fee_type_id
 * @property FineCalc $calc
 * @property string $amount
 * @property int $grace_days
 * @property string|null $max_amount
 * @property bool $is_active
 * @property-read FeeType|null $feeType
 */
#[Fillable(['fee_type_id', 'calc', 'amount', 'grace_days', 'max_amount', 'is_active'])]
class FineRule extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'calc' => FineCalc::class,
            'amount' => 'decimal:2',
            'grace_days' => 'integer',
            'max_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<FeeType, $this>
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }
}
