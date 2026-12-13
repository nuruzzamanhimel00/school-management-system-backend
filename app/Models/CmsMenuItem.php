<?php

namespace App\Models;

use App\Enums\CmsMenuLocation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One fixed menu entry (header or footer). Admins may rename, hide and reorder it, never move or delete it.
 *
 * @property int $id
 * @property string $key
 * @property CmsMenuLocation $location
 * @property int|null $parent_id
 * @property string $label
 * @property string|null $label_bn
 * @property string|null $path
 * @property string|null $page_slug
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['key', 'location', 'parent_id', 'label', 'label_bn', 'path', 'page_slug', 'is_active', 'sort_order'])]
class CmsMenuItem extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['location' => CmsMenuLocation::class, 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
