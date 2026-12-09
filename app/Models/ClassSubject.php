<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_class_id
 * @property int $subject_id
 * @property int|null $academic_group_id
 * @property bool $is_optional
 * @property string|null $full_marks
 * @property string|null $pass_marks
 * @property int $sort_order
 * @property bool $is_active
 */
#[Fillable(['school_class_id', 'subject_id', 'academic_group_id', 'is_optional', 'full_marks', 'pass_marks', 'sort_order', 'is_active'])]
class ClassSubject extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_optional' => 'boolean',
            'is_active' => 'boolean',
            'full_marks' => 'decimal:2',
            'pass_marks' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<AcademicGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }
}
