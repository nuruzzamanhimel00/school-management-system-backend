<?php

namespace App\Http\Resources\Results;

use App\Models\GradeRange;
use App\Models\GradeScale;
use App\Services\Results\GradeScaleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GradeScale
 */
class GradeScaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_default' => $this->is_default,
            'optional_subject_threshold_point' => $this->optional_subject_threshold_point,
            'is_active' => $this->is_active,
            'in_use' => app(GradeScaleService::class)->inUse($this->resource),
            'ranges' => $this->ranges->map(fn (GradeRange $range): array => [
                'id' => $range->id,
                'grade' => $range->grade,
                'min_percent' => $range->min_percent,
                'max_percent' => $range->max_percent,
                'grade_point' => $range->grade_point,
                'remark' => $range->remark,
            ])->values(),
        ];
    }
}
