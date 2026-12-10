<?php

namespace App\Http\Resources\Learning;

use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Topic
 */
class TopicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'chapter_id' => $this->chapter_id, 'title' => $this->title, 'sort_order' => $this->sort_order];
    }
}
