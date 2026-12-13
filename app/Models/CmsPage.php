<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * One fixed public page. The banner picture is the Media Library `image`.
 *
 * @property int $id
 * @property string $slug
 * @property string $path
 * @property string $title
 * @property string|null $title_bn
 * @property string|null $meta_title
 * @property string|null $meta_title_bn
 * @property string|null $meta_description
 * @property string|null $meta_description_bn
 * @property string|null $default_banner
 * @property bool $is_active
 * @property bool $is_locked
 * @property int $sort_order
 * @property Carbon|null $updated_at
 * @property-read Collection<int, CmsPageContent> $contents
 */
#[Fillable(['slug', 'path', 'title', 'title_bn', 'meta_title', 'meta_title_bn', 'meta_description', 'meta_description_bn', 'default_banner', 'is_active', 'is_locked', 'sort_order'])]
class CmsPage extends Model implements HasMedia
{
    use HasImage;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_locked' => 'boolean', 'sort_order' => 'integer'];
    }

    public function imageCollection(): string
    {
        return 'image';
    }

    /**
     * @return HasMany<CmsPageContent, $this>
     */
    public function contents(): HasMany
    {
        return $this->hasMany(CmsPageContent::class)->orderBy('sort_order')->orderBy('id');
    }
}
