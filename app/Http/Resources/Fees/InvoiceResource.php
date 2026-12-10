<?php

namespace App\Http\Resources\Fees;

use App\Enums\PaymentStatus;
use App\Http\Resources\Results\InstitutionBrief;
use Illuminate\Http\Request;

/**
 * One invoice with its lines and the payments recorded against it.
 */
class InvoiceResource extends InvoiceBriefResource
{
    /** The student and guardian view leaves out rejected payments. */
    private bool $panel = false;

    public function forPanel(): static
    {
        $this->panel = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payments = [];

        foreach ($this->allocations->sortBy('payment_id') as $allocation) {
            $payment = $allocation->payment;

            if ($this->panel && $payment->status === PaymentStatus::Rejected) {
                continue;
            }

            $payments[] = [
                'id' => $payment->id,
                'payment_no' => $payment->payment_no,
                'receipt_no' => $payment->receipt_no,
                'payment_date' => $payment->payment_date->format('Y-m-d'),
                'method' => $payment->method->value,
                'status' => $payment->status->value,
                'amount' => $allocation->amount,
            ];
        }

        return parent::toArray($request) + [
            'items' => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'fee_type' => FeeBrief::ref($item->feeType),
                'description' => $item->description,
                'amount' => $item->amount,
                'discount' => $item->discount,
                'fine' => $item->fine,
                'net' => $item->net,
            ])->values()->all(),
            'payments' => $payments,
            'notes' => $this->notes,
            'fine_waived' => $this->fine_waived,
            'cancel_reason' => $this->cancel_reason,
            'institution' => InstitutionBrief::make(),
        ];
    }
}
