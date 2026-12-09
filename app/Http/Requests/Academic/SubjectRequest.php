<?php

namespace App\Http\Requests\Academic;

use App\Enums\SubjectType;
use Illuminate\Validation\Rule;

class SubjectRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', Rule::unique('subjects', 'code')->ignore($this->routeId())],
            'type' => ['required', Rule::enum(SubjectType::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
