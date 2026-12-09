<?php

namespace App\Http\Requests\Admin;

use App\Enums\Locale;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreAdminRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone')],
            'password' => ['required', 'string', Password::defaults()],
            'status' => ['sometimes', Rule::enum(UserStatus::class)],
            'locale' => ['sometimes', Rule::in(Locale::values())],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'distinct', Rule::exists('roles', 'id')->whereNotIn('name', [
                SystemRole::Teacher->value, SystemRole::Student->value, SystemRole::Guardian->value,
            ])],
        ];
    }
}
