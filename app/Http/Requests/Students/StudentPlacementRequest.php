<?php

namespace App\Http\Requests\Students;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Change of section / group / shift / roll within the current session. Every field is optional.
 */
class StudentPlacementRequest extends FormRequest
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
            'section_id' => ['sometimes', 'integer', Rule::exists('sections', 'id')],
            'academic_group_id' => ['sometimes', 'nullable', 'integer', Rule::exists('academic_groups', 'id')],
            'shift_id' => ['sometimes', 'nullable', 'integer', Rule::exists('shifts', 'id')],
            'roll_no' => ['sometimes', 'integer', 'min:1', 'max:9999'],
        ];
    }
}
