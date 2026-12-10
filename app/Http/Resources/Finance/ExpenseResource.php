<?php

namespace App\Http\Resources\Finance;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category->value,
            'amount' => $this->amount,
            'expense_date' => $this->expense_date->toDateString(),
            'method' => $this->method->value,
            'reference' => $this->reference,
            'note' => $this->note,
            'source' => $this->source_type,
            'created_by' => UserBrief::make($this->creator),
        ];
    }
}
