<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $chapter_id
 * @property string $title
 * @property int $sort_order
 * @property-read Chapter $chapter
 */
#[Fillable(['chapter_id', 'title', 'sort_order'])]
class Topic extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['chapter_id' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Chapter, $this>
     */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }
}
