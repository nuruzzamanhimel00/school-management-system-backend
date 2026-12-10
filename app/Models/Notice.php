<?php

namespace App\Models;

use App\Enums\NoticeAudience;
use App\Enums\NoticeType;
use Database\Factories\NoticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string|null $title_bn
 * @property string $body
 * @property string|null $body_bn
 * @property NoticeType $type
 * @property NoticeAudience $audience
 * @property int|null $school_class_id
 * @property int|null $section_id
 * @property bool $is_public
 * @property bool $send_email
 * @property Carbon|null $publish_at
 * @property Carbon|null $expires_at
 * @property bool $is_published
 * @property Carbon|null $published_at
 * @property Carbon|null $email_queued_at
 * @property int|null $created_by
 */
#[Fillable([
    'title', 'title_bn', 'body', 'body_bn', 'type', 'audience', 'school_class_id', 'section_id', 'is_public', 'send_email',
    'publish_at', 'expires_at', 'is_published', 'published_at', 'email_queued_at', 'created_by',
])]
class Notice extends Model
{
    /** @use HasFactory<NoticeFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => NoticeType::class,
            'audience' => NoticeAudience::class,
            'is_public' => 'boolean',
            'send_email' => 'boolean',
            'is_published' => 'boolean',
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'published_at' => 'datetime',
            'email_queued_at' => 'datetime',
        ];
    }

    /**
     * Notices that readers may see now: published and not expired.
     *
     * @param  Builder<Notice>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_published', true)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * draft | scheduled | published | expired
     */
    public function state(): string
    {
        if ($this->is_published) {
            return $this->expires_at !== null && $this->expires_at->isPast() ? 'expired' : 'published';
        }

        return $this->publish_at !== null ? 'scheduled' : 'draft';
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
