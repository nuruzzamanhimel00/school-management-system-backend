<?php

namespace App\Http\Requests\Routine;

use App\Http\Requests\Academic\CatalogRequest;
use Illuminate\Validation\Rule;

class CancellationRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'class_routine_id' => ['required', 'integer', Rule::exists('class_routines', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
