<?php

namespace App\Http\Requests\Students;

use App\Enums\StudentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // "transferred" is only reachable through the transfer action, which records the details.
        return ['status' => ['required', Rule::in([StudentStatus::Active->value, StudentStatus::Inactive->value, StudentStatus::Graduated->value])]];
    }
}
