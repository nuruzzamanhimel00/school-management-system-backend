<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkTeacherAttendanceRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d'],
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*.teacher_id' => ['required', 'integer', 'distinct', Rule::exists('teachers', 'id')],
            'entries.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'entries.*.check_in_at' => ['nullable', 'date_format:H:i'],
            'entries.*.check_out_at' => ['nullable', 'date_format:H:i', 'after:entries.*.check_in_at'],
            'entries.*.late_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'entries.*.early_leave_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'entries.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
