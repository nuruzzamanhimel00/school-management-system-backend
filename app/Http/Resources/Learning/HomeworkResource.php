<?php

namespace App\Http\Resources\Learning;

use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\DocumentResource;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Homework
 */
class HomeworkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type->value,
            'total_marks' => $this->total_marks,
            'due_at' => $this->due_at->toIso8601String(),
            'allow_late' => $this->allow_late,
            'status' => $this->status->value,
            'state' => $this->state(),
            'is_overdue' => $this->due_at->isPast(),
            'publish_at' => $this->publish_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'school_class_id' => $this->school_class_id,
            'section_id' => $this->section_id,
            'subject_id' => $this->subject_id,
            'teacher_id' => $this->teacher_id,
            'class' => Brief::of($this->schoolClass),
            'section' => $this->section === null ? null : SectionBrief::make($this->section),
            'subject' => Brief::of($this->subject),
            'teacher' => Brief::teacher($this->teacher),
            'documents' => DocumentResource::collection($this->documents),
            'submissions_count' => $this->whenCounted('submissions'),
            // Only set for the student and parent panels.
            'submission' => $this->when($this->resource->relationLoaded('ownSubmission'), function (): ?SubmissionResource {
                $submission = $this->resource->getRelation('ownSubmission');

                return $submission instanceof HomeworkSubmission ? SubmissionResource::make($submission) : null;
            }),
        ];
    }
}
