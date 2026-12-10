<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $gallery_album_id
 * @property string $path
 * @property string|null $caption
 * @property int $sort_order
 */
#[Fillable(['gallery_album_id', 'path', 'caption', 'sort_order'])]
class GalleryPhoto extends Model {}
