<?php

namespace App\Http\Resources\PublicSite;

use App\Models\Document;
use App\Models\Notice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Notice
 */
class PublicNoticeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'title_bn' => $this->title_bn,
            'body' => $this->body,
            'body_bn' => $this->body_bn,
            'type' => $this->type->value,
            'published_at' => $this->published_at?->toIso8601String(),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn (Document $document): array => [
                'id' => $document->id,
                'title' => $document->title,
                'original_name' => $document->original_name,
                'size' => $document->size,
            ])->values()->all()),
        ];
    }
}
