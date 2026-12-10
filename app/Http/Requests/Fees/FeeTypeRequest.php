<?php

namespace App\Http\Requests\Fees;

use App\Enums\FeeFrequency;
use App\Http\Requests\Academic\CatalogRequest;
use Illuminate\Validation\Rule;

class FeeTypeRequest extends CatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('fee_types', 'name')->ignore($this->routeId())],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('fee_types', 'code')->ignore($this->routeId())],
            'frequency' => ['required', Rule::in(FeeFrequency::values())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['name_bn' => null]);
    }
}
