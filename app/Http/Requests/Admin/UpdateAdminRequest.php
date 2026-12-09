<?php

namespace App\Http\Requests\Admin;

use App\Enums\Locale;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateAdminRequest extends FormRequest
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
        $admin = $this->route('admin');
        $id = $admin instanceof User ? $admin->getKey() : null;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($id)],
            'password' => ['sometimes', 'nullable', 'string', Password::defaults()],
            'status' => ['sometimes', Rule::enum(UserStatus::class)],
            'locale' => ['sometimes', Rule::in(Locale::values())],
            'must_change_password' => ['sometimes', 'boolean'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['integer', 'distinct', Rule::exists('roles', 'id')->whereNotIn('name', [
                SystemRole::Teacher->value, SystemRole::Student->value, SystemRole::Guardian->value,
            ])],
        ];
    }
}
