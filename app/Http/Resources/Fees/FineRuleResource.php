<?php

namespace App\Http\Resources\Fees;

use App\Models\FineRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FineRule
 */
class FineRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fee_type' => $this->feeType === null ? null : FeeBrief::ref($this->feeType),
            'calc' => $this->calc->value,
            'amount' => $this->amount,
            'grace_days' => $this->grace_days,
            'max_amount' => $this->max_amount,
            'is_active' => $this->is_active,
        ];
    }
}
