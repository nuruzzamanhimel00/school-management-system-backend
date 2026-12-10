<?php

namespace App\Http\Resources\Results;

use App\Models\ExamResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExamResult
 */
class ResultBriefResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $exam = $this->exam;
        $student = $this->student;
        $class = $this->schoolClass;
        $group = $this->academic_group_id === null ? null : $this->group;

        return [
            'id' => $this->id,
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'name_bn' => $exam->name_bn],
            'student' => ['id' => $student->id, 'name' => $student->name, 'name_bn' => $student->name_bn, 'student_uid' => $student->student_uid],
            'roll_no' => $this->enrollment->roll_no,
            'class' => ['id' => $class->id, 'name' => $class->name, 'name_bn' => $class->name_bn],
            'section' => ['id' => $this->section->id, 'name' => $this->section->name],
            'group' => $group === null ? null : ['id' => $group->id, 'name' => $group->name, 'name_bn' => $group->name_bn],
            'total_marks' => $this->total_marks,
            'gpa' => $this->gpa,
            'grade' => $this->grade,
            'result_status' => $this->result_status->value,
            'failed_subject_count' => $this->failed_subject_count,
            'class_position' => $this->class_position,
            'section_position' => $this->section_position,
            'group_position' => $this->group_position,
            'status' => $this->status->value,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
