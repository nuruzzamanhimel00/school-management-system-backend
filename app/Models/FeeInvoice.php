<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $invoice_no
 * @property int $student_id
 * @property int $student_enrollment_id
 * @property int $academic_session_id
 * @property string|null $billing_month
 * @property Carbon $issue_date
 * @property Carbon $due_date
 * @property string $subtotal
 * @property string $discount_total
 * @property string $fine_total
 * @property string $total
 * @property string $paid_total
 * @property string $due_total
 * @property InvoiceStatus $status
 * @property bool $fine_waived
 * @property string|null $cancel_reason
 * @property string|null $notes
 * @property int|null $generated_by
 * @property-read Student $student
 * @property-read StudentEnrollment $enrollment
 * @property-read AcademicSession $academicSession
 * @property-read Collection<int, FeeInvoiceItem> $items
 * @property-read Collection<int, PaymentAllocation> $allocations
 */
#[Fillable(['invoice_no', 'student_id', 'student_enrollment_id', 'academic_session_id', 'billing_month', 'issue_date', 'due_date', 'subtotal', 'discount_total', 'fine_total', 'total', 'paid_total', 'due_total', 'status', 'fine_waived', 'cancel_reason', 'notes', 'generated_by'])]
class FeeInvoice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'fine_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'due_total' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'fine_waived' => 'boolean',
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
     * @return BelongsTo<StudentEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * @return HasMany<FeeInvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(FeeInvoiceItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }
}
