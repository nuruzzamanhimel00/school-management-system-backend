<?php

namespace App\Models;

use App\Enums\FeeFrequency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $name_bn
 * @property string $code
 * @property FeeFrequency $frequency
 * @property bool $is_active
 */
#[Fillable(['name', 'name_bn', 'code', 'frequency', 'is_active'])]
class FeeType extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'frequency' => FeeFrequency::class,
            'is_active' => 'boolean',
        ];
    }
}
