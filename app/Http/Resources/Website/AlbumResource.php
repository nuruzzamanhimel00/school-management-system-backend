<?php

namespace App\Http\Resources\Website;

use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GalleryAlbum
 */
class AlbumResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'cover_url' => $this->cover?->imageUrl(),
            'is_published' => $this->is_published,
            'sort_order' => $this->sort_order,
            'photos_count' => (int) $this->getAttribute('photos_count'),
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn (GalleryPhoto $photo): array => [
                'id' => $photo->id,
                'url' => $photo->imageUrl(),
                'caption' => $photo->caption,
            ])->values()->all()),
        ];
    }
}
