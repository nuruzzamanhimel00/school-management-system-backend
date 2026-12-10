<?php

namespace App\Http\Resources\Learning;

use App\Http\Resources\Academic\SectionBrief;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Lesson
 */
class LessonResource extends JsonResource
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
            'status' => $this->status->value,
            'state' => $this->state(),
            'publish_at' => $this->publish_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'school_class_id' => $this->school_class_id,
            'subject_id' => $this->subject_id,
            'teacher_id' => $this->teacher_id,
            'chapter_id' => $this->chapter_id,
            'topic_id' => $this->topic_id,
            'class' => Brief::of($this->schoolClass),
            'subject' => Brief::of($this->subject),
            'teacher' => Brief::teacher($this->teacher),
            'sections' => $this->sections->map(fn ($section) => SectionBrief::make($section))->values()->all(),
            'chapter' => $this->chapter === null ? null : ['id' => $this->chapter->id, 'title' => $this->chapter->title],
            'topic' => $this->topic === null ? null : ['id' => $this->topic->id, 'title' => $this->topic->title],
            'materials_count' => $this->whenCounted('materials'),
            // Only set for the student and parent panels.
            'completed_at' => $this->when($this->resource->relationLoaded('ownCompletion'), function (): ?string {
                $completion = $this->resource->getRelation('ownCompletion');

                return $completion instanceof LessonCompletion ? $completion->completed_at->toIso8601String() : null;
            }),
            'materials' => MaterialResource::collection($this->whenLoaded('materials')),
        ];
    }
}
