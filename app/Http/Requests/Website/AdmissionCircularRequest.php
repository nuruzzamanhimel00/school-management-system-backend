<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdmissionCircularRequest extends FormRequest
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
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'title' => ['required', 'string', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:15000'],
            'description_bn' => ['nullable', 'string', 'max:15000'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'is_active' => ['sometimes', 'boolean'],
            'classes' => ['required', 'array', 'min:1', 'max:50'],
            'classes.*.school_class_id' => ['required', 'integer', 'distinct', Rule::exists('school_classes', 'id')],
            'classes.*.seats' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }
}
