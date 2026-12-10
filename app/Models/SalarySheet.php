<?php

namespace App\Models;

use App\Enums\SalarySheetStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $teacher_id
 * @property string $month
 * @property string $basic
 * @property string $house_rent
 * @property string $medical
 * @property string $other_allowance
 * @property string $bonus
 * @property string $festival_bonus
 * @property string $deduction
 * @property string $gross
 * @property string $net
 * @property string $paid_total
 * @property SalarySheetStatus $status
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property-read Teacher $teacher
 * @property-read User|null $approver
 */
#[Fillable(['teacher_id', 'month', 'basic', 'house_rent', 'medical', 'other_allowance', 'bonus', 'festival_bonus', 'deduction', 'gross', 'net', 'paid_total', 'status', 'approved_by', 'approved_at'])]
class SalarySheet extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'basic' => 'decimal:2', 'house_rent' => 'decimal:2', 'medical' => 'decimal:2', 'other_allowance' => 'decimal:2',
            'bonus' => 'decimal:2', 'festival_bonus' => 'decimal:2', 'deduction' => 'decimal:2', 'gross' => 'decimal:2',
            'net' => 'decimal:2', 'paid_total' => 'decimal:2', 'status' => SalarySheetStatus::class, 'approved_at' => 'datetime',
        ];
    }

    /**
     * What is still to be paid, in paisa. A cancelled sheet owes nothing.
     */
    public function dueCents(): int
    {
        return $this->status === SalarySheetStatus::Cancelled ? 0 : max(0, Money::toCents($this->net) - Money::toCents($this->paid_total));
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /**
     * @return HasMany<SalaryPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class)->orderBy('payment_date')->orderBy('id');
    }
}
