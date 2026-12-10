<?php

namespace App\Http\Requests\Salary;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalaryStructureRequest extends FormRequest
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
        $money = ['numeric', 'decimal:0,2', 'min:0', 'max:99999999'];

        return [
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'basic_salary' => ['required', ...$money],
            'house_rent' => ['nullable', ...$money],
            'medical_allowance' => ['nullable', ...$money],
            'other_allowance' => ['nullable', ...$money],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
