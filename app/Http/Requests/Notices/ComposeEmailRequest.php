<?php

namespace App\Http\Requests\Notices;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Admin-to-guardian / admin-to-teacher e-mail (spec §11 communication, §14 parent/teacher e-mail).
 */
class ComposeEmailRequest extends FormRequest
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
            'audience' => ['required', Rule::in(['guardians', 'teachers'])],
            'school_class_id' => ['nullable', 'integer', Rule::exists('school_classes', 'id')],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')],
            'student_ids' => ['nullable', 'array', 'max:500'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')],
            'teacher_ids' => ['nullable', 'array', 'max:500'],
            'teacher_ids.*' => ['integer', Rule::exists('teachers', 'id')],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
        ];
    }
}
