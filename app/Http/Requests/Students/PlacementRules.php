<?php

namespace App\Http\Requests\Students;

use Illuminate\Validation\Rule;

/**
 * Validation rules shared by every request that places a student in a section.
 */
final class PlacementRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')],
            'roll_no' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'admission_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'registration_no' => ['nullable', 'string', 'max:60', Rule::unique('students', 'registration_no')],
            'student_uid' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('students', 'student_uid')],
            'optional_subject_ids' => ['sometimes', 'array', 'max:10'],
            'optional_subject_ids.*' => ['integer', Rule::exists('subjects', 'id')],
            'fourth_subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')],
        ];
    }
}
