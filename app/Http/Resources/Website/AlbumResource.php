<?php

namespace App\Http\Resources\Website;

use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Services\Website\PublicImages;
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
            'cover_url' => PublicImages::url($this->cover?->path),
            'is_published' => $this->is_published,
            'sort_order' => $this->sort_order,
            'photos_count' => (int) $this->getAttribute('photos_count'),
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn (GalleryPhoto $photo): array => [
                'id' => $photo->id,
                'url' => PublicImages::url($photo->path),
                'caption' => $photo->caption,
            ])->values()->all()),
        ];
    }
}
