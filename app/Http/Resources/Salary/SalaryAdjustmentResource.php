<?php

namespace App\Http\Resources\Salary;

use App\Models\SalaryAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalaryAdjustment
 */
class SalaryAdjustmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher' => TeacherBrief::make($this->teacher),
            'month' => $this->month,
            'type' => $this->type->value,
            'amount' => $this->amount,
            'reason' => $this->reason,
        ];
    }
}
