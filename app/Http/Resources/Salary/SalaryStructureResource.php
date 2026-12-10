<?php

namespace App\Http\Resources\Salary;

use App\Models\SalaryStructure;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalaryStructure
 */
class SalaryStructureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher' => TeacherBrief::make($this->teacher),
            'basic_salary' => $this->basic_salary,
            'house_rent' => $this->house_rent,
            'medical_allowance' => $this->medical_allowance,
            'other_allowance' => $this->other_allowance,
            'gross' => Money::fromCents(Money::toCents($this->basic_salary) + Money::toCents($this->house_rent)
                + Money::toCents($this->medical_allowance) + Money::toCents($this->other_allowance)),
            'effective_from' => $this->effective_from->toDateString(),
            'is_active' => $this->is_active,
        ];
    }
}
