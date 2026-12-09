<?php

namespace App\Http\Resources\Academic;

use App\Http\Resources\Teachers\TeacherResource;
use App\Models\TeacherSubjectAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TeacherSubjectAssignment
 */
class TeacherSubjectResource extends JsonResource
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
            'subject_id' => $this->subject_id,
            'teacher_id' => $this->teacher_id,
            'session' => $this->whenLoaded('session', fn () => ['id' => $this->session->id, 'name' => $this->session->name]),
            'section' => $this->whenLoaded('section', fn () => SectionBrief::make($this->section)),
            'subject' => $this->whenLoaded('subject', fn () => ['id' => $this->subject->id, 'name' => $this->subject->name, 'name_bn' => $this->subject->name_bn, 'code' => $this->subject->code]),
            'teacher' => $this->whenLoaded('teacher', fn () => TeacherResource::brief($this->teacher)),
        ];
    }
}
