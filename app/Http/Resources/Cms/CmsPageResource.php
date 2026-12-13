<?php

namespace App\Http\Resources\Cms;

use App\Models\CmsPage;
use App\Models\CmsPageContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin edit form of one page. Load `media` and `contents.media` first.
 *
 * @mixin CmsPage
 */
class CmsPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'path' => $this->path,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'meta_title' => $this->meta_title,
            'meta_title_bn' => $this->meta_title_bn,
            'meta_description' => $this->meta_description,
            'meta_description_bn' => $this->meta_description_bn,
            'default_banner' => $this->default_banner,
            'banner_url' => $this->imageUrl(),
            'is_active' => $this->is_active,
            'is_locked' => $this->is_locked,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'contents' => $this->contents->map(fn (CmsPageContent $content): array => [
                'key' => $content->key,
                'type' => $content->type->value,
                'group' => $content->group,
                'label' => $content->label,
                'value' => $content->value,
                'value_bn' => $content->value_bn,
                'default_image' => $content->default_image,
                'image_url' => $content->imageUrl(),
                'sort_order' => $content->sort_order,
            ])->values()->all(),
        ];
    }
}
