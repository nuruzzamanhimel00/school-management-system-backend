<?php

namespace App\Http\Requests\Academic;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TeacherSubjectRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')],
            'subject_id' => [
                'required', 'integer', Rule::exists('subjects', 'id'),
                Rule::unique('teacher_subject_assignments', 'subject_id')
                    ->where('academic_session_id', $this->input('academic_session_id'))
                    ->where('section_id', $this->input('section_id'))
                    ->ignore($this->routeId()),
            ],
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->where('employment_status', 'active')->whereNull('deleted_at')],
        ];
    }

    /**
     * The subject must belong to the class of the section.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $classId = DB::table('sections')->where('id', $this->input('section_id'))->value('school_class_id');

            $assigned = DB::table('class_subjects')
                ->where('school_class_id', $classId)
                ->where('subject_id', $this->input('subject_id'))
                ->exists();

            if (! $assigned) {
                $validator->errors()->add('subject_id', __('messages.subject_not_in_class'));
            }
        }];
    }
}
