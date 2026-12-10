<?php

namespace App\Http\Resources\Certificates;

use App\Http\Resources\DocumentResource;
use Illuminate\Http\Request;

/**
 * A document of the signed-in student: same shape as everywhere, downloaded through the student panel.
 */
class StudentDocumentResource extends DocumentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'download_url' => route('api.v1.student.documents.download', $this->id),
        ]);
    }
}
