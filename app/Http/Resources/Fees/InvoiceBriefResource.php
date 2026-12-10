<?php

namespace App\Http\Resources\Fees;

use App\Enums\InvoiceStatus;
use App\Models\FeeInvoice;
use App\Services\Fees\InvoiceService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Needs the relations loaded by {@see InvoiceService::listQuery()}.
 *
 * @mixin FeeInvoice
 */
class InvoiceBriefResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $open = in_array($this->status, [InvoiceStatus::Unpaid, InvoiceStatus::Partial], true);

        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'student' => FeeBrief::student($this->student),
            'class' => FeeBrief::ref($this->enrollment->schoolClass),
            'section' => ['id' => $this->enrollment->section->id, 'name' => $this->enrollment->section->name],
            'roll_no' => $this->enrollment->roll_no,
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'billing_month' => $this->billing_month,
            'issue_date' => $this->issue_date->format('Y-m-d'),
            'due_date' => $this->due_date->format('Y-m-d'),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'fine_total' => $this->fine_total,
            'total' => $this->total,
            'paid_total' => $this->paid_total,
            'due_total' => $this->due_total,
            'pending_total' => Money::fromCents(Money::toCents($this->resource->getAttribute('pending_total'))),
            'status' => $this->status->value,
            'is_overdue' => $open && $this->due_date->format('Y-m-d') < now()->toDateString(),
        ];
    }
}
