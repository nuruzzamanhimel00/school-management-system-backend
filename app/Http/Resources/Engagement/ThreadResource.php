<?php

namespace App\Http\Resources\Engagement;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the thread list, seen from the signed-in user's side.
 *
 * @mixin Message
 */
class ThreadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $all = collect([$this->resource])->concat($this->replies);
        $last = $this->replies->last() ?? $this->resource;
        $other = $this->resource->counterpart($user->id);

        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'with' => ['user_id' => $other->id, 'name' => $other->name],
            'student' => $this->student ? ['id' => $this->student->id, 'name' => $this->student->name, 'name_bn' => $this->student->name_bn] : null,
            'last_body' => $last->body,
            'last_at' => $last->created_at?->toIso8601String(),
            'unread' => $all->filter(fn (Message $m): bool => $m->recipient_user_id === $user->id && $m->read_at === null)->count(),
        ];
    }
}
