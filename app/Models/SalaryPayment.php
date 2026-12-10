<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $salary_sheet_id
 * @property string $amount
 * @property Carbon $payment_date
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property int|null $paid_by
 * @property-read SalarySheet $sheet
 * @property-read User|null $payer
 */
#[Fillable(['salary_sheet_id', 'amount', 'payment_date', 'method', 'reference', 'paid_by'])]
class SalaryPayment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'payment_date' => 'date', 'method' => PaymentMethod::class];
    }

    /**
     * @return BelongsTo<SalarySheet, $this>
     */
    public function sheet(): BelongsTo
    {
        return $this->belongsTo(SalarySheet::class, 'salary_sheet_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by')->withTrashed();
    }
}
