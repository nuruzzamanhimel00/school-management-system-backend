<?php

namespace App\Http\Resources\Exams;

use App\Http\Resources\Learning\Brief;
use App\Models\Exam;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Exam
 */
class ExamResource extends JsonResource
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
            'exam_type' => ['id' => $this->examType->id, 'name' => $this->examType->name, 'name_bn' => $this->examType->name_bn],
            'academic_session' => ['id' => $this->academicSession->id, 'name' => $this->academicSession->name],
            'start_date' => $this->start_date->format('Y-m-d'),
            'end_date' => $this->end_date->format('Y-m-d'),
            'status' => $this->status->value,
            'classes' => $this->classes->sortBy('level')->map(fn (SchoolClass $class): array => Brief::of($class))->values()->all(),
            'subjects_count' => $this->whenCounted('subjects'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
