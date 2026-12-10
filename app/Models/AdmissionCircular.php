<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $academic_session_id
 * @property string $title
 * @property string|null $title_bn
 * @property string $description
 * @property string|null $description_bn
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property bool $is_active
 * @property-read AcademicSession $academicSession
 */
#[Fillable(['academic_session_id', 'title', 'title_bn', 'description', 'description_bn', 'start_date', 'end_date', 'is_active'])]
class AdmissionCircular extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * @return BelongsToMany<SchoolClass, $this>
     */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'admission_circular_classes')
            ->withPivot('seats')->orderBy('school_classes.sort_order')->orderBy('school_classes.id');
    }

    /**
     * Active circulars that have not ended (the website shows these, including upcoming ones).
     *
     * @param  Builder<AdmissionCircular>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('is_active', true)->whereDate('end_date', '>=', now()->toDateString());
    }

    /**
     * Whether applications are accepted today.
     */
    public function isOpen(): bool
    {
        $today = now()->toDateString();

        return $this->is_active && $this->start_date->toDateString() <= $today && $this->end_date->toDateString() >= $today;
    }
}
