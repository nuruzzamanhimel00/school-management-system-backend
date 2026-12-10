<?php

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payment_id
 * @property int|null $fee_invoice_id
 * @property string $amount
 * @property string $reason
 * @property RefundStatus $status
 * @property int|null $requested_by
 * @property int|null $approved_by
 * @property string|null $rejected_reason
 * @property Carbon|null $refunded_at
 * @property Carbon $created_at
 * @property-read Payment $payment
 * @property-read FeeInvoice|null $invoice
 * @property-read User|null $requester
 * @property-read User|null $approver
 */
#[Fillable(['payment_id', 'fee_invoice_id', 'amount', 'reason', 'status', 'requested_by', 'approved_by', 'rejected_reason', 'refunded_at'])]
class Refund extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => RefundStatus::class,
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<FeeInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FeeInvoice::class, 'fee_invoice_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
