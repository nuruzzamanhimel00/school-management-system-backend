<?php

namespace App\Http\Requests\Salary;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateSalaryRequest extends FormRequest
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
            'teacher_ids' => ['nullable', 'array', 'max:500'],
            'teacher_ids.*' => ['integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
        ];
    }
}
