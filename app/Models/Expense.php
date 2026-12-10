<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property ExpenseCategory $category
 * @property string $amount
 * @property Carbon $expense_date
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string|null $note
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $created_by
 * @property-read User|null $creator
 */
#[Fillable(['title', 'category', 'amount', 'expense_date', 'method', 'reference', 'note', 'source_type', 'source_id', 'created_by'])]
class Expense extends Model
{
    public const SOURCE_SALARY = 'salary_payment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['category' => ExpenseCategory::class, 'method' => PaymentMethod::class, 'amount' => 'decimal:2', 'expense_date' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
