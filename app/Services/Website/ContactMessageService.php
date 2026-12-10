<?php

namespace App\Services\Website;

use App\Enums\ContactStatus;
use App\Models\ContactMessage;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Messages sent through the website contact form. Replies are sent outside the system.
 */
class ContactMessageService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function receive(array $data, ?string $ip): ContactMessage
    {
        return ContactMessage::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'subject' => $data['subject'],
            'message' => $data['message'],
            'status' => ContactStatus::New,
            'ip_address' => $ip,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ContactMessage>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return ContactMessage::query()
            ->when($filters['status'] ?? null, fn (Builder $q, mixed $status) => $q->where('status', $status))
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%$term%")->orWhere('email', 'like', "%$term%")
                ->orWhere('phone', 'like', "%$term%")->orWhere('subject', 'like', "%$term%")))
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * Opening a new message marks it read.
     */
    public function open(int $id): ContactMessage
    {
        $message = ContactMessage::query()->findOrFail($id);

        if ($message->status === ContactStatus::New) {
            $message->forceFill(['status' => ContactStatus::Read])->save();
        }

        return $message;
    }

    public function setStatus(int $id, ContactStatus $status): ContactMessage
    {
        $message = ContactMessage::query()->findOrFail($id);
        $message->forceFill(['status' => $status])->save();

        $this->logger->log('website', 'message_status', $message, "Contact message #{$message->id} marked {$status->value}");

        return $message;
    }

    public function delete(int $id): void
    {
        $message = ContactMessage::query()->findOrFail($id);
        $message->delete();

        $this->logger->log('website', 'message_deleted', $message, "Deleted contact message #{$message->id}");
    }
}
