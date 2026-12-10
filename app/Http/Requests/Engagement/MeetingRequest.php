<?php

namespace App\Http\Requests\Engagement;

use App\Enums\MeetingMode;
use App\Enums\MeetingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MeetingRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:150'],
            'scheduled_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:scheduled_at'],
            'location' => ['nullable', 'string', 'max:150'],
            'mode' => ['required', Rule::enum(MeetingMode::class)],
            'meeting_url' => ['nullable', 'required_if:mode,online', 'url:http,https', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'status' => ['nullable', Rule::enum(MeetingStatus::class)],
        ];
    }
}
