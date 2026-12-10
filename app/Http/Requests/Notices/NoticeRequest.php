<?php

namespace App\Http\Requests\Notices;

use App\Enums\NoticeAudience;
use App\Enums\NoticeType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoticeRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'body_bn' => ['nullable', 'string', 'max:20000'],
            'type' => ['required', Rule::enum(NoticeType::class)],
            'audience' => ['required', Rule::enum(NoticeAudience::class)],
            'school_class_id' => ['nullable', 'integer', Rule::exists('school_classes', 'id'), 'required_if:audience,class'],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id'), 'required_if:audience,section'],
            'is_public' => ['sometimes', 'boolean'],
            'send_email' => ['sometimes', 'boolean'],
            'publish' => ['sometimes', 'boolean'],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:publish_at'],
        ];
    }
}
