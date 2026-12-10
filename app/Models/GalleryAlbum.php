<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $title
 * @property string|null $title_bn
 * @property bool $is_published
 * @property int $sort_order
 * @property-read GalleryPhoto|null $cover
 */
#[Fillable(['title', 'title_bn', 'is_published', 'sort_order'])]
class GalleryAlbum extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @return HasMany<GalleryPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The first photo stands for the album.
     *
     * @return HasOne<GalleryPhoto, $this>
     */
    public function cover(): HasOne
    {
        return $this->hasOne(GalleryPhoto::class)->ofMany(['sort_order' => 'min', 'id' => 'min']);
    }
}
