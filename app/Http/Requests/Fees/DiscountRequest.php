<?php

namespace App\Http\Requests\Fees;

use App\Enums\DiscountCalc;
use App\Enums\DiscountKind;
use App\Http\Requests\Academic\CatalogRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DiscountRequest extends CatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('discounts', 'name')->ignore($this->routeId())],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'kind' => ['required', Rule::in(DiscountKind::values())],
            'calc' => ['required', Rule::in(DiscountCalc::values())],
            'value' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['name_bn' => null]);
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('calc') === DiscountCalc::Percent->value && (float) $this->input('value') > 100) {
                $validator->errors()->add('value', __('fees.percent_too_high'));
            }
        }];
    }
}
