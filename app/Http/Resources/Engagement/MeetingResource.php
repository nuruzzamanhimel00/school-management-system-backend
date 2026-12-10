<?php

namespace App\Http\Resources\Engagement;

use App\Models\ParentTeacherMeeting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ParentTeacherMeeting
 */
class MeetingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'scheduled_at' => $this->scheduled_at->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'location' => $this->location,
            'mode' => $this->mode->value,
            'meeting_url' => $this->meeting_url,
            'status' => $this->status->value,
            'teacher' => $this->teacher ? ['id' => $this->teacher->id, 'name' => $this->teacher->user->name, 'name_bn' => $this->teacher->name_bn] : null,
            'student' => $this->student ? ['id' => $this->student->id, 'name' => $this->student->name, 'name_bn' => $this->student->name_bn] : null,
        ];
    }
}
