<?php

namespace App\Http\Requests\Academic;

use Illuminate\Validation\Rule;

class SyllabusRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'title' => [
                'required', 'string', 'max:200',
                Rule::unique('syllabi', 'title')
                    ->where('academic_session_id', $this->input('academic_session_id'))
                    ->where('school_class_id', $this->input('school_class_id'))
                    ->where('subject_id', $this->input('subject_id'))
                    ->ignore($this->routeId()),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'nctb_reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
