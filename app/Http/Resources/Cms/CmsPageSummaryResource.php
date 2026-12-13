<?php

namespace App\Http\Resources\Cms;

use App\Models\CmsPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the admin page list. Needs `contents_count`.
 *
 * @mixin CmsPage
 */
class CmsPageSummaryResource extends JsonResource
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
            'is_active' => $this->is_active,
            'is_locked' => $this->is_locked,
            'contents_count' => (int) $this->getAttribute('contents_count'),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
