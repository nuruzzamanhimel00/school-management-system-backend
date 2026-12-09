<?php

namespace App\Http\Requests\Academic;

use Illuminate\Validation\Rule;

class AcademicGroupRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('academic_groups', 'name')->ignore($this->routeId())],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
