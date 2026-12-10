<?php

namespace App\Models;

use App\Enums\CertificateType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property CertificateType $type
 * @property string $name
 * @property string $title
 * @property string|null $title_bn
 * @property string $body
 * @property string|null $body_bn
 * @property string|null $signatory_title
 * @property bool $is_active
 */
#[Fillable(['type', 'name', 'title', 'title_bn', 'body', 'body_bn', 'signatory_title', 'is_active'])]
class CertificateTemplate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CertificateType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}
