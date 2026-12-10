<?php

namespace App\Http\Requests\Exams;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SeatPlanRequest extends FormRequest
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
            'school_class_ids' => ['required', 'array', 'min:1', 'max:30'],
            'school_class_ids.*' => ['integer', 'distinct', Rule::exists('school_classes', 'id')],
            'classroom_ids' => ['required', 'array', 'min:1', 'max:100'],
            'classroom_ids.*' => ['integer', 'distinct', Rule::exists('classrooms', 'id')],
        ];
    }
}
