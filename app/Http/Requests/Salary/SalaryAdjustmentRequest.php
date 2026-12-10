<?php

namespace App\Http\Requests\Salary;

use App\Enums\SalaryAdjustmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalaryAdjustmentRequest extends FormRequest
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
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'month' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::enum(SalaryAdjustmentType::class)],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
