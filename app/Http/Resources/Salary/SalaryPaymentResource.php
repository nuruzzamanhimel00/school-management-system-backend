<?php

namespace App\Http\Resources\Salary;

use App\Http\Resources\Finance\UserBrief;
use App\Models\SalaryPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalaryPayment
 */
class SalaryPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sheet' => ['id' => $this->sheet->id, 'month' => $this->sheet->month],
            'teacher' => TeacherBrief::make($this->sheet->teacher),
            'amount' => $this->amount,
            'payment_date' => $this->payment_date->toDateString(),
            'method' => $this->method->value,
            'reference' => $this->reference,
            'paid_by' => UserBrief::make($this->payer),
        ];
    }
}
