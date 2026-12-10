<?php

namespace App\Http\Requests\Learning;

use App\Enums\LessonStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LessonRequest extends FormRequest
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
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            // The teacher panel always writes in the signed-in teacher's name.
            'teacher_id' => $this->routeIs('api.v1.admin.*') ? ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')] : ['exclude'],
            'section_ids' => ['nullable', 'array', 'max:50'],
            'section_ids.*' => ['integer', 'distinct'],
            'chapter_id' => ['nullable', 'integer'],
            'topic_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', Rule::enum(LessonStatus::class)],
            'publish_at' => ['nullable', 'date'],
        ];
    }
}
