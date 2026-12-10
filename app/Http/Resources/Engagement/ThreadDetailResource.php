<?php

namespace App\Http\Resources\Engagement;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class ThreadDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $other = $this->resource->counterpart($user->id);

        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'with' => ['user_id' => $other->id, 'name' => $other->name],
            'student' => $this->student ? ['id' => $this->student->id, 'name' => $this->student->name, 'name_bn' => $this->student->name_bn] : null,
            'messages' => collect([$this->resource])->concat($this->replies)->map(fn (Message $m): array => [
                'id' => $m->id,
                'body' => $m->body,
                'sent_at' => $m->created_at?->toIso8601String(),
                'mine' => $m->sender_user_id === $user->id,
                'read_at' => $m->read_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
