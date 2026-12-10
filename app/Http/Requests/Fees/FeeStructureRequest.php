<?php

namespace App\Http\Requests\Fees;

use App\Http\Requests\Academic\CatalogRequest;
use App\Models\FeeStructure;
use App\Services\Fees\FeeStructureService;
use Illuminate\Validation\Validator;

class FeeStructureRequest extends CatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'fee_type_id' => ['required', 'integer', 'exists:fee_types,id'],
            'school_class_id' => ['nullable', 'integer', 'exists:school_classes,id'],
            'academic_group_id' => ['nullable', 'integer', 'exists:academic_groups,id'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'due_day' => ['nullable', 'integer', 'between:1,28'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['school_class_id' => null, 'academic_group_id' => null, 'due_day' => null]);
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

            $taken = FeeStructure::query()
                ->where('academic_session_id', $this->integer('academic_session_id'))
                ->where('fee_type_id', $this->integer('fee_type_id'))
                ->where('scope_key', FeeStructureService::scopeKey($this->input('school_class_id'), $this->input('academic_group_id')))
                ->when($this->routeId() !== null, fn ($q) => $q->whereKeyNot($this->routeId()))
                ->exists();

            if ($taken) {
                $validator->errors()->add('fee_type_id', __('fees.structure_exists'));
            }
        }];
    }
}
