<?php

namespace App\Http\Requests\Academic;

use App\Enums\SessionStatus;
use Illuminate\Validation\Rule;

class AcademicSessionRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('academic_sessions', 'name')->ignore($this->routeId())],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'is_current' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(SessionStatus::class)],
        ];
    }
}
