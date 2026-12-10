<?php

namespace App\Http\Resources\Engagement;

use App\Http\Resources\Students\StudentResource;
use App\Models\Complaint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Complaint
 */
class ComplaintResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'subject' => $this->subject,
            'body' => $this->body,
            'status' => $this->status->value,
            'response' => $this->response,
            'responded_at' => $this->responded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'role' => $this->user->student ? 'student' : ($this->user->guardian ? 'guardian' : null),
            ],
            'student' => $this->student ? StudentResource::brief($this->student) : null,
            'responder' => $this->responder ? ['id' => $this->responder->id, 'name' => $this->responder->name] : null,
        ];
    }
}
