<?php

namespace App\Models;

use App\Enums\CmsContentType;
use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

/**
 * One editable slot of a page (a text, or a picture). An empty value means "use the frontend default".
 *
 * @property int $id
 * @property int $cms_page_id
 * @property string $key
 * @property CmsContentType $type
 * @property string $group
 * @property string $label
 * @property string|null $value
 * @property string|null $value_bn
 * @property string|null $default_image
 * @property int $sort_order
 */
#[Fillable(['cms_page_id', 'key', 'type', 'group', 'label', 'value', 'value_bn', 'default_image', 'sort_order'])]
class CmsPageContent extends Model implements HasMedia
{
    use HasImage;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => CmsContentType::class, 'sort_order' => 'integer'];
    }

    public function imageCollection(): string
    {
        return 'image';
    }

    /**
     * @return BelongsTo<CmsPage, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'cms_page_id');
    }
}
