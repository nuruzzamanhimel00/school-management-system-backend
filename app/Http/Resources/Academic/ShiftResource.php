<?php

namespace App\Http\Resources\Academic;

use App\Models\Shift;
use App\Support\TimeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Shift
 */
class ShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'start_time' => TimeValue::short($this->start_time),
            'end_time' => TimeValue::short($this->end_time),
            'is_active' => $this->is_active,
            'periods_count' => $this->whenCounted('periods'),
            'sections_count' => $this->whenCounted('sections'),
        ];
    }
}
