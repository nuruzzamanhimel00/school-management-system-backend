<?php

namespace App\Http\Requests\Teachers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOwnTeacherProfileRequest extends FormRequest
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
            'name_bn' => ['sometimes', 'nullable', 'string', 'max:150'],
            'father_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'mother_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'blood_group' => ['sometimes', 'nullable', 'string', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:30'],
            'phone' => ['sometimes', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/', Rule::unique('users', 'phone')->ignore($this->user()?->getKey())],
            'present_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'permanent_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'photo' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
