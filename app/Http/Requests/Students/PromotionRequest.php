<?php

namespace App\Http\Requests\Students;

use App\Enums\PromotionOutcome;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromotionRequest extends FormRequest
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
            'from_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'to_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'to_school_class_id' => ['required_with:to_section_id', 'nullable', 'integer', Rule::exists('school_classes', 'id')],
            'to_section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')],
            'repeat_section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')],
            'academic_group_id' => ['nullable', 'integer', Rule::exists('academic_groups', 'id')],
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*.student_id' => ['required', 'integer', 'distinct'],
            'items.*.outcome' => ['required', Rule::enum(PromotionOutcome::class)],
        ];
    }
}
