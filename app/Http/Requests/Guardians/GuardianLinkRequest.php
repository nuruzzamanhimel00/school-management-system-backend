<?php

namespace App\Http\Requests\Guardians;

use App\Enums\GuardianRelation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardianLinkRequest extends FormRequest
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
        return [
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'relation' => ['required', Rule::enum(GuardianRelation::class)],
            'is_primary' => ['sometimes', 'boolean'],
            'can_receive_email' => ['sometimes', 'boolean'],
        ];
    }
}
