<?php

namespace App\Http\Requests\Fees;

use App\Http\Requests\Academic\CatalogRequest;
use App\Models\StudentFeeOverride;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class FeeOverrideRequest extends CatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'fee_type_id' => ['required', 'integer', 'exists:fee_types,id'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['reason' => null]);
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $taken = StudentFeeOverride::query()
                ->where('student_id', $this->integer('student_id'))
                ->where('academic_session_id', $this->integer('academic_session_id'))
                ->where('fee_type_id', $this->integer('fee_type_id'))
                ->when($this->routeId() !== null, fn ($q) => $q->whereKeyNot($this->routeId()))
                ->exists();

            if ($taken) {
                $validator->errors()->add('fee_type_id', __('fees.override_exists'));
            }
        }];
    }
}
