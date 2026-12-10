<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;

/**
 * @property int $id
 * @property int $gallery_album_id
 * @property string|null $caption
 * @property int $sort_order
 */
#[Fillable(['gallery_album_id', 'caption', 'sort_order'])]
class GalleryPhoto extends Model implements HasMedia
{
    use HasImage;

    public function imageCollection(): string
    {
        return 'image';
    }
}
