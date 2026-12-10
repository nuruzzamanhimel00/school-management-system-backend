<?php

namespace App\Http\Requests\Students;

use App\Enums\Gender;
use App\Enums\GuardianRelation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The admission form (spec §5), used for offline applications, edits of a pending application and the
 * one-step admission. Subclasses add the placement fields.
 */
class AdmissionApplicationRequest extends FormRequest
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
        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')],
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')],
            'academic_group_id' => ['nullable', 'integer', Rule::exists('academic_groups', 'id')],
            'shift_id' => ['nullable', 'integer', Rule::exists('shifts', 'id')],
            'applicant_name' => ['required', 'string', 'max:150'],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'applicant_email' => ['nullable', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'blood_group' => ['nullable', 'string', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'religion' => ['nullable', 'string', 'max:30'],
            'birth_registration_no' => ['nullable', 'string', 'regex:/^\d{10,20}$/'],
            'father_name' => ['required', 'string', 'max:150'],
            'father_phone' => ['nullable', 'string', self::PHONE],
            'mother_name' => ['required', 'string', 'max:150'],
            'mother_phone' => ['nullable', 'string', self::PHONE],
            'guardian_name' => ['required', 'string', 'max:150'],
            'guardian_relation' => ['required', Rule::enum(GuardianRelation::class)],
            'guardian_phone' => ['required', 'string', self::PHONE],
            'guardian_email' => ['nullable', 'email:rfc', 'max:190'],
            'guardian_nid' => ['nullable', 'string', 'regex:/^(\d{10}|\d{13}|\d{17})$/'],
            'guardian_occupation' => ['nullable', 'string', 'max:120'],
            'present_address' => ['required', 'string', 'max:500'],
            'permanent_address' => ['required', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', self::PHONE],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'previous_class' => ['nullable', 'string', 'max:60'],
            'previous_result' => ['nullable', 'string', 'max:120'],
        ];
    }
}
