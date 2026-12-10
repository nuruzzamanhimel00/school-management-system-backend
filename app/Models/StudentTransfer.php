<?php

namespace App\Models;

use App\Enums\TransferType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property TransferType $type
 * @property int|null $from_section_id
 * @property int|null $to_section_id
 * @property Carbon $transfer_date
 * @property string|null $reason
 * @property string|null $destination_school
 * @property int|null $certificate_id
 * @property int|null $created_by
 * @property-read Section|null $fromSection
 * @property-read Section|null $toSection
 */
#[Fillable(['student_id', 'type', 'from_section_id', 'to_section_id', 'transfer_date', 'reason', 'destination_school', 'certificate_id', 'created_by'])]
class StudentTransfer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => TransferType::class, 'transfer_date' => 'date'];
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'from_section_id');
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function toSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'to_section_id');
    }
}
