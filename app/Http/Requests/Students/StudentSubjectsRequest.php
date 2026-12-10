<?php

namespace App\Http\Requests\Students;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentSubjectsRequest extends FormRequest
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
            'optional_subject_ids' => ['present', 'array', 'max:10'],
            'optional_subject_ids.*' => ['integer', Rule::exists('subjects', 'id')],
            'fourth_subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')],
        ];
    }
}
