<?php

namespace App\Http\Resources\Fees;

use App\Models\StudentFeeOverride;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StudentFeeOverride
 */
class FeeOverrideResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student' => FeeBrief::student($this->student),
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'fee_type' => FeeBrief::ref($this->feeType),
            'amount' => $this->amount,
            'reason' => $this->reason,
        ];
    }
}
