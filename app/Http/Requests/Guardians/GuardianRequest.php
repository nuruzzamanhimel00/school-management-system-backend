<?php

namespace App\Http\Requests\Guardians;

use App\Enums\GuardianRelation;
use App\Models\Guardian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardianRequest extends FormRequest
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
        $id = $this->route('id');
        $guardian = is_numeric($id) ? Guardian::query()->withTrashed()->find((int) $id) : null;
        $userId = $guardian?->user_id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],
            // The login uses this address, so it must not collide with another account.
            'email' => ['nullable', 'email:rfc', 'max:190', Rule::unique('guardians', 'email')->ignore($guardian?->id), Rule::unique('users', 'email')->ignore($userId)],
            'nid' => ['nullable', 'string', 'regex:/^(\d{10}|\d{13}|\d{17})$/'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact' => ['nullable', 'string', 'max:60'],
            'create_account' => ['sometimes', 'boolean'],
            'student_links' => ['sometimes', 'array', 'max:20'],
            'student_links.*.student_id' => ['required', 'integer', 'distinct', Rule::exists('students', 'id')],
            'student_links.*.relation' => ['required', Rule::enum(GuardianRelation::class)],
            'student_links.*.is_primary' => ['sometimes', 'boolean'],
            'student_links.*.can_receive_email' => ['sometimes', 'boolean'],
        ];
    }
}
