<?php

namespace App\Http\Resources\Exams;

use App\Http\Resources\Learning\Brief;
use App\Models\ExamInvigilator;
use App\Support\TimeValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExamInvigilator
 */
class InvigilatorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $paper = $this->examSubject;

        return [
            'id' => $this->id,
            'exam_id' => $this->exam_id,
            'date' => $this->date->format('Y-m-d'),
            'classroom' => ['id' => $this->classroom->id, 'name' => $this->classroom->name, 'room_no' => $this->classroom->room_no],
            'teacher' => Brief::teacher($this->teacher),
            'exam_subject' => $paper === null ? null : [
                'id' => $paper->id,
                'subject' => Brief::of($paper->subject),
                'class' => Brief::of($paper->schoolClass),
                'start_time' => TimeValue::short($paper->start_time),
                'duration_minutes' => $paper->duration_minutes,
            ],
        ];
    }
}
