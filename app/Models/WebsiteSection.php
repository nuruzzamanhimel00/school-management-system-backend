<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * @property int $id
 * @property string $key
 * @property string $title
 * @property string|null $title_bn
 * @property string $content
 * @property string|null $content_bn
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'title', 'title_bn', 'content', 'content_bn', 'meta_title', 'meta_description', 'sort_order', 'is_active'])]
class WebsiteSection extends Model implements HasMedia
{
    use HasImage;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function imageCollection(): string
    {
        return 'image';
    }
}
