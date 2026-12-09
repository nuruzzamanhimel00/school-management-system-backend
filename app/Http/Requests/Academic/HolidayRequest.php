<?php

namespace App\Http\Requests\Academic;

use App\Enums\HolidayType;
use Illuminate\Validation\Rule;

class HolidayRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'title_bn' => ['nullable', 'string', 'max:150'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'type' => ['required', Rule::enum(HolidayType::class)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
