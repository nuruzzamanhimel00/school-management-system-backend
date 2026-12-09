<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\Syllabus;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $route = match ($this->documentable_type) {
            Teacher::class => 'api.v1.admin.teachers.documents.download',
            Syllabus::class => 'api.v1.admin.syllabi.documents.download',
            default => null,
        };

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'created_at' => $this->created_at?->toIso8601String(),
            'download_url' => $route === null ? null : route($route, [$this->documentable_id, $this->id]),
        ];
    }
}
