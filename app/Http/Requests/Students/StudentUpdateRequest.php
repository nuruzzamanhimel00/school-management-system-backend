<?php

namespace App\Http\Requests\Students;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentUpdateRequest extends FormRequest
{
    private const PHONE = 'regex:/^(?:\+?88)?01[3-9]\d{8}$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'student_uid' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('students', 'student_uid')->ignore($id)],
            'registration_no' => ['nullable', 'string', 'max:60', Rule::unique('students', 'registration_no')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'blood_group' => ['nullable', 'string', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'religion' => ['nullable', 'string', 'max:30'],
            'birth_registration_no' => ['nullable', 'string', 'regex:/^\d{10,20}$/'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'father_phone' => ['nullable', 'string', self::PHONE],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'mother_phone' => ['nullable', 'string', self::PHONE],
            'present_address' => ['required', 'string', 'max:500'],
            'permanent_address' => ['required', 'string', 'max:500'],
            'emergency_contact_name' => ['required', 'string', 'max:150'],
            'emergency_contact_phone' => ['required', 'string', self::PHONE],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'previous_class' => ['nullable', 'string', 'max:60'],
            'previous_result' => ['nullable', 'string', 'max:120'],
            'admission_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
