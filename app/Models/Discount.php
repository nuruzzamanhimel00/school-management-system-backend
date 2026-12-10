<?php

namespace App\Models;

use App\Enums\DiscountCalc;
use App\Enums\DiscountKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $name_bn
 * @property DiscountKind $kind
 * @property DiscountCalc $calc
 * @property string $value
 * @property bool $is_active
 */
#[Fillable(['name', 'name_bn', 'kind', 'calc', 'value', 'is_active'])]
class Discount extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DiscountKind::class,
            'calc' => DiscountCalc::class,
            'value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
