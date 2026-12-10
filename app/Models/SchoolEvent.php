<?php

namespace App\Models;

use App\Enums\SchoolEventCategory;
use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * An institution event (spec §18). Not the academic calendar, which is {@see CalendarEvent}.
 *
 * @property int $id
 * @property string $title
 * @property string|null $title_bn
 * @property string $description
 * @property string|null $description_bn
 * @property SchoolEventCategory $category
 * @property Carbon $start_at
 * @property Carbon|null $end_at
 * @property string|null $location
 * @property bool $is_public
 * @property bool $is_published
 * @property int|null $created_by
 */
#[Fillable(['title', 'title_bn', 'description', 'description_bn', 'category', 'start_at', 'end_at', 'location', 'is_public', 'is_published', 'created_by'])]
class SchoolEvent extends Model implements HasMedia
{
    use HasImage, SoftDeletes;

    protected $table = 'events';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SchoolEventCategory::class, 'start_at' => 'datetime', 'end_at' => 'datetime',
            'is_public' => 'boolean', 'is_published' => 'boolean',
        ];
    }

    /**
     * Not over yet: it ends later than now, or (without an end) it starts today or later.
     *
     * @param  Builder<SchoolEvent>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('end_at', '>=', now())
            ->orWhere(fn (Builder $open) => $open->whereNull('end_at')->where('start_at', '>=', now()->startOfDay())));
    }

    /**
     * The exact complement of {@see scopeUpcoming()}.
     *
     * @param  Builder<SchoolEvent>  $query
     */
    public function scopePast(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('end_at', '<', now())
            ->orWhere(fn (Builder $open) => $open->whereNull('end_at')->where('start_at', '<', now()->startOfDay())));
    }

    public function imageCollection(): string
    {
        return 'image';
    }
}
