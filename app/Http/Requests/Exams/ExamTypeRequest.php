<?php

namespace App\Http\Requests\Exams;

use App\Http\Requests\Academic\CatalogRequest;
use Illuminate\Validation\Rule;

class ExamTypeRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('exam_types', 'name')->ignore($this->routeId())],
            'name_bn' => ['nullable', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30', Rule::unique('exam_types', 'code')->ignore($this->routeId())],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
