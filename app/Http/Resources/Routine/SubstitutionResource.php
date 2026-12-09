<?php

namespace App\Http\Resources\Routine;

use App\Http\Resources\Teachers\TeacherResource;
use App\Models\RoutineSubstitution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RoutineSubstitution
 */
class SubstitutionResource extends JsonResource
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
            'substitute_teacher_id' => $this->substitute_teacher_id,
            'reason' => $this->reason,
            'routine' => new RoutineResource($this->whenLoaded('routine')),
            'substitute' => $this->whenLoaded('substitute', fn () => TeacherResource::brief($this->substitute)),
        ];
    }
}
