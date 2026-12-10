<?php

namespace App\Http\Resources\Learning;

use App\Models\LessonMaterial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LessonMaterial
 */
class MaterialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'title' => $this->title,
            'url' => $this->url,
            'body' => $this->body,
            'file' => $this->document === null ? null : ['name' => $this->document->original_name, 'mime' => $this->document->mime, 'size' => $this->document->size],
            'sort_order' => $this->sort_order,
            'downloads_count' => $this->whenCounted('downloads'),
        ];
    }
}
