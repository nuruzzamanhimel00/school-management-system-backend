<?php

namespace App\Http\Resources\Fees;

use App\Models\FeeStructure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FeeStructure
 */
class FeeStructureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'fee_type' => FeeBrief::ref($this->feeType) + ['frequency' => $this->feeType->frequency->value],
            'class' => $this->schoolClass === null ? null : FeeBrief::ref($this->schoolClass),
            'group' => $this->group === null ? null : FeeBrief::ref($this->group),
            'amount' => $this->amount,
            'due_day' => $this->due_day,
            'is_active' => $this->is_active,
        ];
    }
}
