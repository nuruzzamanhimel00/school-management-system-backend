<?php

namespace App\Http\Resources\Notices;

use App\Models\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmailLog
 */
class EmailLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'recipient_email' => $this->recipient_email,
            'recipient_name' => $this->recipient_name,
            'locale' => $this->locale,
            'subject' => $this->subject,
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'error' => $this->error,
            'related_type' => $this->related_type !== null ? class_basename($this->related_type) : null,
            'related_id' => $this->related_id,
            'queued_at' => $this->queued_at->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
        ];
    }
}
