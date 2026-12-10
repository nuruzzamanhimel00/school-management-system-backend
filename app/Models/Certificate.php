<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $certificate_template_id
 * @property CertificateType $type
 * @property string $certificate_no
 * @property string $subject_type
 * @property int $subject_id
 * @property Carbon $issued_date
 * @property int|null $issued_by
 * @property array<string, mixed> $data
 * @property CertificateStatus $status
 * @property string|null $revoked_reason
 * @property Carbon|null $revoked_at
 * @property-read CertificateTemplate $template
 * @property-read User $issuer
 */
#[Fillable(['certificate_template_id', 'type', 'certificate_no', 'subject_type', 'subject_id', 'issued_date', 'issued_by', 'data', 'status', 'revoked_reason', 'revoked_at'])]
class Certificate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CertificateType::class,
            'issued_date' => 'date',
            'data' => 'array',
            'status' => CertificateStatus::class,
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CertificateTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
