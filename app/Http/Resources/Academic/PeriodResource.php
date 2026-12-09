<?php

namespace App\Http\Resources\Academic;

use App\Models\Period;
use App\Support\TimeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Period
 */
class PeriodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shift_id' => $this->shift_id,
            'name' => $this->name,
            'start_time' => TimeValue::short($this->start_time),
            'end_time' => TimeValue::short($this->end_time),
            'sort_order' => $this->sort_order,
            'is_break' => $this->is_break,
            'shift' => $this->whenLoaded('shift', fn () => ['id' => $this->shift->id, 'name' => $this->shift->name, 'name_bn' => $this->shift->name_bn]),
        ];
    }
}
