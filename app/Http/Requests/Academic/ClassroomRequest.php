<?php

namespace App\Http\Requests\Academic;

use Illuminate\Validation\Rule;

class ClassroomRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('classrooms', 'name')->ignore($this->routeId())],
            'room_no' => ['nullable', 'string', 'max:30'],
            'building' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
