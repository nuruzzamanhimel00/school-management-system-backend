<?php

namespace App\Http\Resources\Website;

use App\Models\WebsiteSection;
use App\Services\Website\PublicImages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebsiteSection
 */
class SectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'content' => $this->content,
            'content_bn' => $this->content_bn,
            'image_url' => PublicImages::url($this->image_path),
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
