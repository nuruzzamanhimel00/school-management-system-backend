<?php

namespace App\Http\Requests\Routine;

use App\Enums\Weekday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoutineRequest extends FormRequest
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
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')],
            'period_id' => ['required', 'integer', Rule::exists('periods', 'id')],
            'day_of_week' => ['required', 'integer', Rule::in(Weekday::values())],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
