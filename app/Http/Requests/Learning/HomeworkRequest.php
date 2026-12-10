<?php

namespace App\Http\Requests\Learning;

use App\Enums\HomeworkStatus;
use App\Enums\HomeworkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HomeworkRequest extends FormRequest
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
            'section_id' => [$admin ? 'nullable' : 'required', 'integer', Rule::exists('sections', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'teacher_id' => $admin ? ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')] : ['exclude'],
            'type' => ['required', Rule::enum(HomeworkType::class)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:20000'],
            'total_marks' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'due_at' => ['required', 'date'],
            'allow_late' => ['nullable', 'boolean'],
            'status' => ['required', Rule::enum(HomeworkStatus::class)],
            'publish_at' => ['nullable', 'date'],
        ];
    }
}
