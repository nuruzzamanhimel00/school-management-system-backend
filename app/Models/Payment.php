<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $payment_no
 * @property string|null $receipt_no
 * @property int $student_id
 * @property Carbon $payment_date
 * @property string $amount
 * @property string $allocated_amount
 * @property string $advance_amount
 * @property PaymentMethod $method
 * @property string|null $transaction_ref
 * @property string|null $bank_name
 * @property PaymentStatus $status
 * @property int|null $received_by
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $rejected_reason
 * @property string|null $note
 * @property Carbon $created_at
 * @property-read Student $student
 * @property-read User|null $receiver
 * @property-read User|null $verifier
 * @property-read User|null $approver
 * @property-read Collection<int, PaymentAllocation> $allocations
 * @property-read Collection<int, Refund> $refunds
 */
#[Fillable(['payment_no', 'receipt_no', 'student_id', 'payment_date', 'amount', 'allocated_amount', 'advance_amount', 'method', 'transaction_ref', 'bank_name', 'status', 'received_by', 'verified_by', 'verified_at', 'approved_by', 'approved_at', 'rejected_reason', 'note'])]
class Payment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'advance_amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
