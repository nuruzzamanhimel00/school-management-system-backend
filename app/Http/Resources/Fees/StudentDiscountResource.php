<?php

namespace App\Http\Resources\Fees;

use App\Models\StudentDiscount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StudentDiscount
 */
class StudentDiscountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student' => FeeBrief::student($this->student),
            'discount' => FeeBrief::ref($this->discount) + ['kind' => $this->discount->kind->value, 'calc' => $this->discount->calc->value, 'value' => $this->discount->value],
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'fee_type' => $this->feeType === null ? null : FeeBrief::ref($this->feeType),
            'valid_from' => $this->valid_from?->format('Y-m-d'),
            'valid_to' => $this->valid_to?->format('Y-m-d'),
            'remarks' => $this->remarks,
            'approved_by' => FeeBrief::user($this->approver),
        ];
    }
}
