<?php

namespace App\Http\Requests\Salary;

use App\Enums\SalaryAdjustmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::enum(SalaryAdjustmentType::class)],
            'calc' => ['required', Rule::in(['fixed', 'percent_of_basic'])],
            'value' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', $this->input('calc') === 'percent_of_basic' ? 'max:500' : 'max:99999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
