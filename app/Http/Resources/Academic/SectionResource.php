<?php

namespace App\Http\Resources\Academic;

use App\Models\Section;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Section
 */
class SectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_class_id' => $this->school_class_id,
            'shift_id' => $this->shift_id,
            'name' => $this->name,
            'capacity' => $this->capacity,
            'classroom_id' => $this->classroom_id,
            'is_active' => $this->is_active,
            'class' => $this->whenLoaded('schoolClass', fn () => ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name, 'name_bn' => $this->schoolClass->name_bn]),
            'shift' => $this->whenLoaded('shift', fn () => $this->shift ? ['id' => $this->shift->id, 'name' => $this->shift->name, 'name_bn' => $this->shift->name_bn] : null),
            'classroom' => $this->whenLoaded('classroom', fn () => $this->classroom ? ['id' => $this->classroom->id, 'name' => $this->classroom->name] : null),
        ];
    }
}
