<?php

namespace App\Http\Requests\Exams;

use App\Http\Requests\Academic\CatalogRequest;
use Illuminate\Validation\Rule;

class ExamRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $sessionId = $this->integer('academic_session_id');

        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'exam_type_id' => ['required', 'integer', Rule::exists('exam_types', 'id')],
            'name' => ['required', 'string', 'max:150', Rule::unique('exams', 'name')
                ->where('academic_session_id', $sessionId)->whereNull('deleted_at')->ignore($this->routeId())],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'class_ids' => ['required', 'array', 'min:1', 'max:30'],
            'class_ids.*' => ['integer', 'distinct', Rule::exists('school_classes', 'id')],
        ];
    }
}
