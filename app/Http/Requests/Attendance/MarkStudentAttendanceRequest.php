<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkStudentAttendanceRequest extends FormRequest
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
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')],
            'entries' => ['required', 'array', 'min:1', 'max:300'],
            'entries.*.student_enrollment_id' => ['required', 'integer', 'distinct'],
            'entries.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'entries.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
