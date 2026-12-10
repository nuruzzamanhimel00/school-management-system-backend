<?php

namespace App\Http\Requests\Fees;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaymentRequest extends FormRequest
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
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'method' => ['required', Rule::in(PaymentMethod::values())],
            'transaction_ref' => ['nullable', 'required_unless:method,cash', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'allocations' => ['nullable', 'array', 'max:100'],
            'allocations.*.fee_invoice_id' => ['required', 'integer', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'approve_now' => ['sometimes', 'boolean'],
        ];
    }
}
