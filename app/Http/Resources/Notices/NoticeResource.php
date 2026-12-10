<?php

namespace App\Http\Resources\Notices;

use App\Http\Resources\Academic\SectionBrief;
use App\Http\Resources\DocumentResource;
use App\Models\Notice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Notice
 */
class NoticeResource extends JsonResource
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
            'audience' => $this->audience->value,
            'school_class_id' => $this->school_class_id,
            'section_id' => $this->section_id,
            'class' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass ? ['id' => $this->schoolClass->id, 'name' => $this->schoolClass->name, 'name_bn' => $this->schoolClass->name_bn] : null),
            'section' => $this->whenLoaded('section', fn () => $this->section ? SectionBrief::make($this->section) : null),
            'is_public' => $this->is_public,
            'send_email' => $this->send_email,
            'state' => $this->state(),
            'is_published' => $this->is_published,
            'publish_at' => $this->publish_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'email_queued_at' => $this->email_queued_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
