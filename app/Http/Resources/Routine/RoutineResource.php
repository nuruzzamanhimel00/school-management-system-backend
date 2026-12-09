<?php

namespace App\Http\Resources\Routine;

use App\Enums\Weekday;
use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\Teachers\TeacherResource;
use App\Models\ClassRoutine;
use App\Support\TimeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ClassRoutine
 */
class RoutineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_session_id' => $this->academic_session_id,
            'section_id' => $this->section_id,
            'period_id' => $this->period_id,
            'day_of_week' => $this->day_of_week,
            'day' => Weekday::from($this->day_of_week)->key(),
            'subject_id' => $this->subject_id,
            'teacher_id' => $this->teacher_id,
            'classroom_id' => $this->classroom_id,
            'is_active' => $this->is_active,
            'section' => $this->whenLoaded('section', fn () => SectionBrief::make($this->section)),
            'period' => $this->whenLoaded('period', fn () => [
                'id' => $this->period->id,
                'name' => $this->period->name,
                'start_time' => TimeValue::short($this->period->start_time),
                'end_time' => TimeValue::short($this->period->end_time),
                'sort_order' => $this->period->sort_order,
            ]),
            'subject' => $this->whenLoaded('subject', fn () => ['id' => $this->subject->id, 'name' => $this->subject->name, 'name_bn' => $this->subject->name_bn, 'code' => $this->subject->code]),
            'teacher' => $this->whenLoaded('teacher', fn () => TeacherResource::brief($this->teacher)),
            'classroom' => $this->whenLoaded('classroom', fn () => $this->classroom ? ['id' => $this->classroom->id, 'name' => $this->classroom->name] : null),
        ];
    }
}
