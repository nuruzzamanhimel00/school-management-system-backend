<?php

namespace App\Http\Resources\Cms;

use App\Models\CmsPage;
use App\Models\CmsPageContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One page of the public payload. A hidden page keeps its slug and path but exposes no content.
 *
 * @mixin CmsPage
 */
class PublicCmsPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'path' => $this->path,
            'is_active' => $this->is_active,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'meta_title' => $this->meta_title,
            'meta_title_bn' => $this->meta_title_bn,
            'meta_description' => $this->meta_description,
            'meta_description_bn' => $this->meta_description_bn,
            'banner_url' => $this->imageUrl(),
            'default_banner' => $this->default_banner,
            // Cast to an object: an empty PHP array would serialize as [] instead of {}.
            'contents' => (object) ($this->is_active ? $this->contents->mapWithKeys(
                fn (CmsPageContent $content): array => [$content->key => [
                    'type' => $content->type->value,
                    'value' => $content->value,
                    'value_bn' => $content->value_bn,
                    'image_url' => $content->imageUrl(),
                    'default_image' => $content->default_image,
                ]],
            )->all() : []),
        ];
    }
}
