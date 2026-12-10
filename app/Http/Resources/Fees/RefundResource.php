<?php

namespace App\Http\Resources\Fees;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
class RefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment' => ['id' => $this->payment->id, 'payment_no' => $this->payment->payment_no, 'receipt_no' => $this->payment->receipt_no],
            'student' => FeeBrief::student($this->payment->student),
            'invoice' => $this->invoice === null ? null : ['id' => $this->invoice->id, 'invoice_no' => $this->invoice->invoice_no],
            'amount' => $this->amount,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'requested_by' => FeeBrief::user($this->requester),
            'approved_by' => FeeBrief::user($this->approver),
            'rejected_reason' => $this->rejected_reason,
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
