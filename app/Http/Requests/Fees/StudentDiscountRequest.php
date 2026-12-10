<?php

namespace App\Http\Requests\Fees;

use App\Enums\DiscountCalc;
use App\Http\Requests\Academic\CatalogRequest;
use App\Models\Discount;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StudentDiscountRequest extends CatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'discount_id' => ['required', 'integer', 'exists:discounts,id'],
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'fee_type_id' => ['nullable', 'integer', 'exists:fee_types,id'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('valid_from'), 'after_or_equal:valid_from')],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['fee_type_id' => null, 'valid_from' => null, 'valid_to' => null, 'remarks' => null]);
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ! $this->filled('fee_type_id')
                && Discount::query()->find($this->integer('discount_id'))?->calc === DiscountCalc::Fixed) {
                $validator->errors()->add('fee_type_id', __('fees.fixed_discount_needs_type'));
            }
        }];
    }
}
