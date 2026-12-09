<?php

namespace App\Http\Requests\Routine;

use App\Http\Requests\Academic\CatalogRequest;
use Illuminate\Validation\Rule;

class SubstitutionRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'class_routine_id' => ['required', 'integer', Rule::exists('class_routines', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'substitute_teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
