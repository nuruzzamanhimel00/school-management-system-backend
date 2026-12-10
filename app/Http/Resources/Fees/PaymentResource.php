<?php

namespace App\Http\Resources\Fees;

use App\Models\Payment;
use App\Services\Fees\PaymentService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Needs the relations loaded by {@see PaymentService::listQuery()}.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_no' => $this->payment_no,
            'receipt_no' => $this->receipt_no,
            'student' => FeeBrief::student($this->student),
            'payment_date' => $this->payment_date->format('Y-m-d'),
            'amount' => $this->amount,
            'allocated_amount' => $this->allocated_amount,
            'advance_amount' => $this->advance_amount,
            'refunded_amount' => Money::fromCents(Money::toCents($this->resource->getAttribute('refunded_amount'))),
            'method' => $this->method->value,
            'transaction_ref' => $this->transaction_ref,
            'bank_name' => $this->bank_name,
            'note' => $this->note,
            'status' => $this->status->value,
            'received_by' => FeeBrief::user($this->receiver),
            'verified_by' => FeeBrief::user($this->verifier),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'approved_by' => FeeBrief::user($this->approver),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_reason' => $this->rejected_reason,
            'created_at' => $this->created_at->toIso8601String(),
            'allocations' => $this->allocations->map(fn ($allocation): array => [
                'fee_invoice_id' => $allocation->fee_invoice_id,
                'invoice_no' => $allocation->invoice->invoice_no,
                'billing_month' => $allocation->invoice->billing_month,
                'amount' => $allocation->amount,
                'invoice_due_total' => $allocation->invoice->due_total,
            ])->values()->all(),
        ];
    }
}
