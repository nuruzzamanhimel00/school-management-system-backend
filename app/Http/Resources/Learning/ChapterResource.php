<?php

namespace App\Http\Resources\Learning;

use App\Models\Chapter;
use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Chapter
 */
class ChapterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_class_id' => $this->school_class_id,
            'subject_id' => $this->subject_id,
            'title' => $this->title,
            'sort_order' => $this->sort_order,
            'topics' => $this->topics->map(fn (Topic $topic): array => ['id' => $topic->id, 'title' => $topic->title, 'sort_order' => $topic->sort_order])->values()->all(),
        ];
    }
}
