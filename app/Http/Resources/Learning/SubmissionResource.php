<?php

namespace App\Http\Resources\Learning;

use App\Http\Resources\DocumentResource;
use App\Models\HomeworkSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HomeworkSubmission
 */
class SubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'submitted_at' => $this->submitted_at->toIso8601String(),
            'body' => $this->body,
            'is_late' => $this->is_late,
            'status' => $this->status->value,
            'marks' => $this->marks === null ? null : (float) $this->marks,
            'feedback' => $this->feedback,
            'checked_at' => $this->checked_at?->toIso8601String(),
            'documents' => DocumentResource::collection($this->documents),
        ];
    }
}
