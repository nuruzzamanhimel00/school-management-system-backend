<?php

namespace App\Http\Requests\Fees;

use App\Enums\FeeFrequency;
use App\Models\FeeType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GenerateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'fee_type_ids' => ['required', 'array', 'min:1', 'max:30'],
            'fee_type_ids.*' => ['integer', 'distinct', Rule::exists('fee_types', 'id')->where('is_active', true)],
            'school_class_id' => ['nullable', 'integer', 'exists:school_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'billing_month' => ['nullable', 'date_format:Y-m'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ! $this->filled('billing_month')
                && FeeType::query()->whereIn('id', (array) $this->input('fee_type_ids'))->where('frequency', FeeFrequency::Monthly)->exists()) {
                $validator->errors()->add('billing_month', __('fees.billing_month_required'));
            }
        }];
    }
}
