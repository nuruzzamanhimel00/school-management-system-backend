<?php

namespace App\Http\Requests\Academic;

use App\Enums\ClassStage;
use Illuminate\Validation\Rule;

class SchoolClassRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('school_classes', 'name')->ignore($this->routeId())],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'level' => ['required', 'integer', 'between:1,12', Rule::unique('school_classes', 'level')->ignore($this->routeId())],
            'stage' => ['nullable', Rule::enum(ClassStage::class)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'group_ids' => ['sometimes', 'array'],
            'group_ids.*' => ['integer', 'distinct', Rule::exists('academic_groups', 'id')],
        ];
    }
}
