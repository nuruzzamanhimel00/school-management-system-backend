<?php

namespace App\Http\Requests\Teachers;

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\TeacherType;
use App\Models\Teacher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) and update (PUT/PATCH) of a teacher with their login account. On update the password
 * is optional and unique rules ignore the teacher being edited.
 */
class TeacherRequest extends FormRequest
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
        $teacher = is_numeric($id) ? Teacher::query()->withTrashed()->find((int) $id) : null;
        $creating = $teacher === null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($teacher?->user_id)],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:8', 'max:100'],
            'employee_id' => ['nullable', 'string', 'max:40', Rule::unique('teachers', 'employee_id')->ignore($teacher?->id)],
            'name_bn' => ['nullable', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'blood_group' => ['nullable', 'string', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'religion' => ['nullable', 'string', 'max:30'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/', Rule::unique('users', 'phone')->ignore($teacher?->user_id)],
            'nid' => ['nullable', 'string', 'regex:/^(\d{10}|\d{13}|\d{17})$/'],
            'present_address' => ['nullable', 'string', 'max:500'],
            'permanent_address' => ['nullable', 'string', 'max:500'],
            'joining_date' => ['required', 'date_format:Y-m-d'],
            'designation' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'teacher_type' => ['required', Rule::enum(TeacherType::class)],
            'employment_status' => ['sometimes', Rule::enum(EmploymentStatus::class)],
            'qualifications' => ['sometimes', 'array', 'max:20'],
            'qualifications.*.degree' => ['required', 'string', 'max:150'],
            'qualifications.*.institution' => ['required', 'string', 'max:200'],
            'qualifications.*.board_or_university' => ['nullable', 'string', 'max:200'],
            'qualifications.*.passing_year' => ['nullable', 'integer', 'between:1950,2100'],
            'qualifications.*.result' => ['nullable', 'string', 'max:50'],
            'experiences' => ['sometimes', 'array', 'max:20'],
            'experiences.*.organization' => ['required', 'string', 'max:200'],
            'experiences.*.designation' => ['required', 'string', 'max:150'],
            'experiences.*.from_date' => ['required', 'date_format:Y-m-d'],
            'experiences.*.to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:experiences.*.from_date'],
            'experiences.*.description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
