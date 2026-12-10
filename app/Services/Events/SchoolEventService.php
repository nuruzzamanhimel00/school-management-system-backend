<?php

namespace App\Services\Events;

use App\Exceptions\DomainException;
use App\Models\Notice;
use App\Models\SchoolEvent;
use App\Models\User;
use App\Services\Notices\NoticeService;
use App\Support\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Institution events (spec §18). Images are on the public disk, like profile photos.
 */
class SchoolEventService
{
    private const FIELDS = ['title', 'title_bn', 'description', 'description_bn', 'category', 'start_at', 'end_at', 'location', 'is_public'];

    public function __construct(
        private readonly NoticeService $notices,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SchoolEvent>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = SchoolEvent::query()
            ->when($filters['category'] ?? null, fn (Builder $q, mixed $value) => $q->where('category', $value))
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('title', 'like', "%$term%")->orWhere('title_bn', 'like', "%$term%")->orWhere('location', 'like', "%$term%")));

        $published = $filters['is_published'] ?? null;

        if ($published !== null && $published !== '') {
            $query->where('is_published', filter_var($published, FILTER_VALIDATE_BOOLEAN));
        }

        return $this->ordered($query, is_string($filters['when'] ?? null) ? $filters['when'] : null)->paginate($perPage);
    }

    /**
     * What the panels see.
     *
     * @return LengthAwarePaginator<int, SchoolEvent>
     */
    public function published(string $when, int $perPage): LengthAwarePaginator
    {
        return $this->ordered(SchoolEvent::query()->where('is_published', true), $when)->paginate($perPage);
    }

    public function find(int $id): SchoolEvent
    {
        return SchoolEvent::query()->findOrFail($id);
    }

    public function findPublished(int $id): SchoolEvent
    {
        return SchoolEvent::query()->where('is_published', true)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $image, User $actor): SchoolEvent
    {
        $event = SchoolEvent::query()->create($this->fields($data) + [
            'image_path' => $image !== null ? $this->storeImage($image) : null,
            'created_by' => $actor->id,
        ]);

        $this->logger->log('events', 'created', $event, "Created event #{$event->id}");

        return $this->find($event->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SchoolEvent $event, array $data, ?UploadedFile $image): SchoolEvent
    {
        $old = $event->image_path;
        $event->fill($this->fields($data));

        if ($image !== null) {
            $event->image_path = $this->storeImage($image);
        } elseif (filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $event->image_path = null;
        }

        $event->save();

        if ($old !== null && $old !== $event->image_path) {
            Storage::disk('public')->delete($old);
        }

        $this->logger->log('events', 'updated', $event, "Updated event #{$event->id}", ['fields' => array_keys($data)]);

        return $this->find($event->id);
    }

    public function delete(SchoolEvent $event): void
    {
        $event->delete();

        $this->logger->log('events', 'deleted', $event, "Deleted event #{$event->id}");
    }

    public function setPublished(SchoolEvent $event, bool $published): SchoolEvent
    {
        $event->forceFill(['is_published' => $published])->save();

        $this->logger->log('events', $published ? 'published' : 'unpublished', $event, ($published ? 'Published' : 'Unpublished')." event #{$event->id}");

        return $this->find($event->id);
    }

    /**
     * The "event notice": a published notice built from the event, e-mailed when asked.
     */
    public function announce(SchoolEvent $event, string $audience, bool $sendEmail, User $actor): Notice
    {
        if (! $event->is_published) {
            throw new DomainException(__('school_events.not_published'), 'event_not_published');
        }

        $bangla = $event->title_bn !== null || $event->description_bn !== null;

        $notice = $this->notices->create([
            'title' => $event->title,
            'title_bn' => $event->title_bn,
            'body' => $this->noticeBody($event, $event->description, 'en'),
            'body_bn' => $bangla ? $this->noticeBody($event, $event->description_bn ?? $event->description, 'bn') : null,
            'type' => 'general',
            'audience' => $audience,
            'is_public' => $event->is_public,
            'send_email' => $sendEmail,
            'publish' => true,
        ], $actor);

        $this->logger->log('events', 'announced', $event, "Announced event #{$event->id}", ['notice_id' => $notice->id]);

        return $notice;
    }

    private function noticeBody(SchoolEvent $event, string $description, string $locale): string
    {
        $date = fn (CarbonInterface $at): string => $at->copy()->settings(['locale' => $locale])->translatedFormat('j F Y, g:i A');
        $when = $date($event->start_at).($event->end_at !== null ? ' – '.$date($event->end_at) : '');

        $lines = [$description, '', __('school_events.announce_when', ['when' => $when], $locale)];

        if ($event->location !== null) {
            $lines[] = __('school_events.announce_where', ['where' => $event->location], $locale);
        }

        return implode("\n", $lines);
    }

    /**
     * Upcoming soonest first; past and the unfiltered list newest first.
     *
     * @param  Builder<SchoolEvent>  $query
     * @return Builder<SchoolEvent>
     */
    private function ordered(Builder $query, ?string $when): Builder
    {
        return match ($when) {
            'upcoming' => $query->upcoming()->orderBy('start_at')->orderBy('id'),
            'past' => $query->past()->orderByDesc('start_at')->orderByDesc('id'),
            default => $query->orderByDesc('start_at')->orderByDesc('id'),
        };
    }

    private function storeImage(UploadedFile $image): string
    {
        $path = $image->store('events', 'public');

        if ($path === false) {
            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        return $path;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(self::FIELDS));
    }
}
