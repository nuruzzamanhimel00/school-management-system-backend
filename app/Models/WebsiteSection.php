<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $title
 * @property string|null $title_bn
 * @property string $content
 * @property string|null $content_bn
 * @property string|null $image_path
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'title', 'title_bn', 'content', 'content_bn', 'image_path', 'meta_title', 'meta_description', 'sort_order', 'is_active'])]
class WebsiteSection extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
