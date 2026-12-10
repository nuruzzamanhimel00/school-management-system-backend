<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property int $fee_type_id
 * @property int|null $school_class_id
 * @property int|null $academic_group_id
 * @property string $scope_key
 * @property string $amount
 * @property int|null $due_day
 * @property bool $is_active
 * @property-read AcademicSession $academicSession
 * @property-read FeeType $feeType
 * @property-read SchoolClass|null $schoolClass
 * @property-read AcademicGroup|null $group
 */
#[Fillable(['academic_session_id', 'fee_type_id', 'school_class_id', 'academic_group_id', 'scope_key', 'amount', 'due_day', 'is_active'])]
class FeeStructure extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_day' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * @return BelongsTo<FeeType, $this>
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return BelongsTo<AcademicGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }
}
