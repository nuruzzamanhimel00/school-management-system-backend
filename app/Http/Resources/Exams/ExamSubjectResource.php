<?php

namespace App\Http\Resources\Exams;

use App\Http\Resources\Learning\Brief;
use App\Models\ExamSubject;
use App\Services\Exams\ExamSubjectService;
use App\Support\TimeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExamSubject
 */
class ExamSubjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'exam_id' => $this->exam_id,
            'class' => Brief::of($this->schoolClass),
            'subject' => Brief::of($this->subject) + ['code' => $this->subject->code],
            'exam_date' => $this->exam_date?->format('Y-m-d'),
            'start_time' => TimeValue::short($this->start_time),
            'duration_minutes' => $this->duration_minutes,
            'classroom' => $this->classroom === null ? null : ['id' => $this->classroom->id, 'name' => $this->classroom->name, 'room_no' => $this->classroom->room_no],
            'total_marks' => $this->total_marks,
            'pass_marks' => $this->pass_marks,
        ];

        foreach (ExamSubjectService::COMPONENTS as $component) {
            $data[$component.'_max'] = $this->resource->getAttribute($component.'_max');
        }

        return $data;
    }
}
