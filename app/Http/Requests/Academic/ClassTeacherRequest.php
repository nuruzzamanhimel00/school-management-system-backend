<?php

namespace App\Http\Requests\Academic;

use Illuminate\Validation\Rule;

class ClassTeacherRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'section_id' => [
                'required', 'integer', Rule::exists('sections', 'id'),
                Rule::unique('class_teacher_assignments', 'section_id')
                    ->where('academic_session_id', $this->input('academic_session_id'))
                    ->ignore($this->routeId()),
            ],
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->where('employment_status', 'active')->whereNull('deleted_at')],
        ];
    }
}
