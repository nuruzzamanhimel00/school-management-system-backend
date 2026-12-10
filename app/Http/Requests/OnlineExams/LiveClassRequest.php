<?php

namespace App\Http\Requests\OnlineExams;

use App\Enums\LiveClassPlatform;
use App\Enums\LiveClassStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LiveClassRequest extends FormRequest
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
        $admin = $this->routeIs('api.v1.admin.*');

        return [
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'teacher_id' => $admin ? ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')] : ['exclude'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'platform' => ['required', Rule::enum(LiveClassPlatform::class)],
            'meeting_url' => ['required', 'string', 'max:500', 'url:https'],
            'meeting_password' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(LiveClassStatus::class)],
        ];
    }
}
