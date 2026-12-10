<?php

namespace App\Http\Resources\Salary;

use App\Http\Resources\Results\InstitutionBrief;
use App\Models\SalaryAdjustment;
use App\Models\SalarySheet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A salary sheet with its payments, adjustments and the institution header.
 *
 * @mixin SalarySheet
 */
class PayslipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SalarySheet $sheet */
        $sheet = $this->resource;
        $sheet->loadMissing(['payments.payer', 'payments.sheet.teacher.user']);

        $adjustments = SalaryAdjustment::query()->with('teacher.user')
            ->where('teacher_id', $sheet->teacher_id)->where('month', $sheet->month)->orderBy('id')->get();

        return (new SalarySheetResource($sheet))->toArray($request) + [
            'payments' => SalaryPaymentResource::collection($sheet->payments),
            'adjustments' => SalaryAdjustmentResource::collection($adjustments),
            'institution' => InstitutionBrief::make(),
        ];
    }
}
