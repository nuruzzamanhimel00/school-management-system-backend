<?php

namespace App\Http\Requests\OnlineExams;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OnlineExamRequest extends FormRequest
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
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'section_ids' => ['nullable', 'array', 'max:50'],
            'section_ids.*' => ['integer', 'distinct', Rule::exists('sections', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'pass_marks' => ['required', 'numeric', 'min:0', 'max:100000'],
            'randomize_questions' => ['nullable', 'boolean'],
            'show_result' => ['nullable', 'boolean'],
        ];
    }
}
