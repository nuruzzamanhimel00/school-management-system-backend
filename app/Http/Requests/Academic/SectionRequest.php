<?php

namespace App\Http\Requests\Academic;

use Illuminate\Validation\Rule;

class SectionRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'shift_id' => ['nullable', 'integer', Rule::exists('shifts', 'id')],
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('sections', 'name')
                    ->where('school_class_id', $this->input('school_class_id'))
                    ->where('shift_id', $this->input('shift_id'))
                    ->ignore($this->routeId()),
            ],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
