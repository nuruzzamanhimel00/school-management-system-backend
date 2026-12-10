<?php

namespace App\Models;

use App\Enums\MaterialType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $lesson_id
 * @property MaterialType $type
 * @property string $title
 * @property int|null $document_id
 * @property string|null $url
 * @property string|null $body
 * @property int $sort_order
 * @property-read Document|null $document
 */
#[Fillable(['lesson_id', 'type', 'title', 'document_id', 'url', 'body', 'sort_order'])]
class LessonMaterial extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['lesson_id' => 'integer', 'type' => MaterialType::class, 'document_id' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return HasMany<LessonDownload, $this>
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(LessonDownload::class);
    }
}
