<?php

namespace App\Http\Requests\Routine;

use App\Enums\Weekday;
use App\Support\SchoolPreferences;
use Closure;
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
            'day_of_week' => ['bail', 'required', 'integer', Rule::in(Weekday::values()), function (string $attribute, mixed $value, Closure $fail): void {
                if (app(SchoolPreferences::class)->isOffDay(Weekday::from((int) $value))) {
                    $fail(__('messages.routine_off_day'));
                }
            }],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
