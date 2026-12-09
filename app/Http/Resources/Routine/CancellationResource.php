<?php

namespace App\Http\Resources\Routine;

use App\Models\RoutineCancellation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RoutineCancellation
 */
class CancellationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'class_routine_id' => $this->class_routine_id,
            'date' => $this->date->toDateString(),
            'reason' => $this->reason,
            'routine' => new RoutineResource($this->whenLoaded('routine')),
        ];
    }
}
