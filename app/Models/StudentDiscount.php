<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $discount_id
 * @property int|null $fee_type_id
 * @property int $academic_session_id
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 * @property string|null $remarks
 * @property int|null $approved_by
 * @property-read Student $student
 * @property-read Discount $discount
 * @property-read FeeType|null $feeType
 * @property-read AcademicSession $academicSession
 * @property-read User|null $approver
 */
#[Fillable(['student_id', 'discount_id', 'fee_type_id', 'academic_session_id', 'valid_from', 'valid_to', 'remarks', 'approved_by'])]
class StudentDiscount extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Discount, $this>
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * @return BelongsTo<FeeType, $this>
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
