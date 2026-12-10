<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $fee_invoice_id
 * @property int $fee_type_id
 * @property string $description
 * @property string $amount
 * @property string $discount
 * @property string $fine
 * @property string $net
 * @property-read FeeType $feeType
 * @property-read FeeInvoice $invoice
 */
#[Fillable(['fee_invoice_id', 'fee_type_id', 'description', 'amount', 'discount', 'fine', 'net'])]
class FeeInvoiceItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'fine' => 'decimal:2',
            'net' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<FeeType, $this>
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    /**
     * @return BelongsTo<FeeInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FeeInvoice::class, 'fee_invoice_id');
    }
}
