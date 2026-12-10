<?php

namespace App\Http\Resources\Certificates;

use App\Models\CertificateTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CertificateTemplate
 */
class CertificateTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'name' => $this->name,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'body' => $this->body,
            'body_bn' => $this->body_bn,
            'signatory_title' => $this->signatory_title,
            'is_active' => $this->is_active,
            'certificates_count' => (int) ($this->certificates_count ?? 0),
        ];
    }
}
