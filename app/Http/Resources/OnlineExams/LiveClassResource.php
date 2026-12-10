<?php

namespace App\Http\Resources\OnlineExams;

use App\Enums\LiveClassStatus;
use App\Http\Resources\Learning\Brief;
use App\Models\LiveClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LiveClass
 */
class LiveClassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var LiveClass $live */
        $live = $this->resource;
        $student = $request->routeIs('api.v1.student.*');
        // Students no longer need the link once the class is over or off.
        $hidden = $student && in_array($live->status, [LiveClassStatus::Completed, LiveClassStatus::Cancelled], true);

        return [
            'id' => $live->id,
            'title' => $live->title,
            'description' => $live->description,
            'class' => Brief::of($live->schoolClass),
            'section' => $live->section === null ? null : ['id' => $live->section->id, 'name' => $live->section->name],
            'subject' => Brief::of($live->subject),
            'teacher' => Brief::teacher($live->teacher),
            'scheduled_at' => $live->scheduled_at->toIso8601String(),
            'duration_minutes' => $live->duration_minutes,
            'platform' => $live->platform->value,
            'meeting_url' => $hidden ? null : $live->meeting_url,
            'meeting_password' => $hidden ? null : $live->meeting_password,
            'status' => $live->status->value,
            // A teacher is only ever given their own classes.
            'can_edit' => ! $student && ($request->routeIs('api.v1.teacher.*') || (bool) $request->user()?->can('online_exams.live_classes.update')),
        ];
    }
}
