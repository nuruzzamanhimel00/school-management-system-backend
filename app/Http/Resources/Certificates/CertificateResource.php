<?php

namespace App\Http\Resources\Certificates;

use App\Http\Resources\Results\InstitutionBrief;
use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything comes from the snapshot taken when the certificate was issued.
 *
 * @mixin Certificate
 */
class CertificateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->data;

        return [
            'id' => $this->id,
            'certificate_no' => $this->certificate_no,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'issued_date' => $this->issued_date->toDateString(),
            'holder' => ['type' => 'student', 'id' => $this->subject_id] + $data['holder'],
            'title' => $data['title'],
            'title_bn' => $data['title_bn'],
            'body' => $data['body'],
            'body_bn' => $data['body_bn'],
            'signatory_title' => $data['signatory_title'],
            'revoked_reason' => $this->revoked_reason,
            'institution' => InstitutionBrief::make(),
        ];
    }
}
