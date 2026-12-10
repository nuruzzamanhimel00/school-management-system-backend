<?php

namespace App\Http\Requests\Fees;

use App\Enums\FineCalc;
use App\Http\Requests\Academic\CatalogRequest;
use App\Models\FineRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class FineRuleRequest extends CatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fee_type_id' => ['nullable', 'integer', 'exists:fee_types,id'],
            'calc' => ['required', Rule::in(FineCalc::values())],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'grace_days' => ['sometimes', 'integer', 'between:0,365'],
            'max_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['fee_type_id' => null, 'max_amount' => null]);
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->boolean('is_active', true)) {
                return;
            }

            $query = FineRule::query()->where('is_active', true)
                ->when($this->routeId() !== null, fn ($q) => $q->whereKeyNot($this->routeId()));
            $this->filled('fee_type_id') ? $query->where('fee_type_id', $this->integer('fee_type_id')) : $query->whereNull('fee_type_id');

            if ($query->exists()) {
                $validator->errors()->add('fee_type_id', __('fees.fine_rule_exists'));
            }
        }];
    }
}
