<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string|null $title_bn
 * @property string $slug
 * @property string $body
 * @property string|null $body_bn
 * @property string|null $image_path
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property bool $is_published
 * @property Carbon|null $published_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
#[Fillable(['title', 'title_bn', 'slug', 'body', 'body_bn', 'image_path', 'meta_title', 'meta_description', 'is_published', 'published_at', 'created_by'])]
class NewsPost extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    /**
     * @param  Builder<NewsPost>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_published', true);
    }
}
