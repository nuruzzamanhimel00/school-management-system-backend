<?php

namespace App\Models;

use App\Enums\ClassStage;
use Database\Factories\SchoolClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $name_bn
 * @property int $level
 * @property ClassStage $stage
 * @property int $sort_order
 * @property bool $is_active
 */
#[Fillable(['name', 'name_bn', 'level', 'stage', 'sort_order', 'is_active'])]
class SchoolClass extends Model
{
    /** @use HasFactory<SchoolClassFactory> */
    use HasFactory;

    protected $table = 'school_classes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['stage' => ClassStage::class, 'is_active' => 'boolean', 'level' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsToMany<AcademicGroup, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(AcademicGroup::class, 'class_groups')->orderBy('academic_groups.name');
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    /**
     * @return HasMany<ClassSubject, $this>
     */
    public function classSubjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class);
    }
}
