<?php

namespace App\Http\Resources\Salary;

use App\Http\Resources\Finance\UserBrief;
use App\Models\SalarySheet;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalarySheet
 */
class SalarySheetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SalarySheet $sheet */
        $sheet = $this->resource;

        return [
            'id' => $sheet->id,
            'teacher' => TeacherBrief::make($sheet->teacher),
            'month' => $sheet->month,
            'basic' => $sheet->basic,
            'house_rent' => $sheet->house_rent,
            'medical' => $sheet->medical,
            'other_allowance' => $sheet->other_allowance,
            'bonus' => $sheet->bonus,
            'festival_bonus' => $sheet->festival_bonus,
            'deduction' => $sheet->deduction,
            'gross' => $sheet->gross,
            'net' => $sheet->net,
            'paid_total' => $sheet->paid_total,
            'due_total' => Money::fromCents($sheet->dueCents()),
            'status' => $sheet->status->value,
            'approved_by' => UserBrief::make($sheet->approver),
            'approved_at' => $sheet->approved_at?->toIso8601String(),
        ];
    }
}
