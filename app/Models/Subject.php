<?php

namespace App\Models;

use App\Enums\SubjectType;
use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $name_bn
 * @property string $code
 * @property SubjectType $type
 * @property bool $is_active
 */
#[Fillable(['name', 'name_bn', 'code', 'type', 'is_active'])]
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => SubjectType::class, 'is_active' => 'boolean'];
    }
}
