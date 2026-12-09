<?php

namespace App\Http\Resources\Academic;

use App\Models\Classroom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Classroom
 */
class ClassroomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'room_no' => $this->room_no,
            'building' => $this->building,
            'capacity' => $this->capacity,
            'is_active' => $this->is_active,
        ];
    }
}
