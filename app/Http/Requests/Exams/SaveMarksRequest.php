<?php

namespace App\Http\Requests\Exams;

use App\Services\Exams\ExamSubjectService;
use Illuminate\Foundation\Http\FormRequest;

class SaveMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Component maxima depend on the paper and are checked by the service.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'exam_subject_id' => ['required', 'integer'],
            'section_id' => ['required', 'integer'],
            'submit' => ['sometimes', 'boolean'],
            'marks' => ['present', 'array', 'max:300'],
            'marks.*.student_enrollment_id' => ['required', 'integer', 'distinct'],
            'marks.*.is_absent' => ['sometimes', 'boolean'],
        ];

        foreach (ExamSubjectService::COMPONENTS as $component) {
            $rules["marks.*.$component"] = ['nullable', 'numeric', 'min:0', 'max:1000'];
        }

        return $rules;
    }
}
