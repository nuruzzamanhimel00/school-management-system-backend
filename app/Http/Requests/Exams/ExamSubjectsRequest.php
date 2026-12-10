<?php

namespace App\Http\Requests\Exams;

use App\Services\Exams\ExamSubjectService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExamSubjectsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules that compare fields of a row (component sum, pass marks, dates, clashes) live in the service.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'subjects' => ['present', 'array', 'max:40'],
            'subjects.*.subject_id' => ['required', 'integer', 'distinct', Rule::exists('subjects', 'id')],
            'subjects.*.exam_date' => ['nullable', 'date_format:Y-m-d'],
            'subjects.*.start_time' => ['nullable', 'date_format:H:i'],
            'subjects.*.duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'subjects.*.classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')],
            'subjects.*.total_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'subjects.*.pass_marks' => ['required', 'numeric', 'min:0', 'max:1000'],
        ];

        foreach (ExamSubjectService::COMPONENTS as $component) {
            $rules["subjects.*.{$component}_max"] = ['nullable', 'numeric', 'min:0', 'max:1000'];
        }

        return $rules;
    }
}
