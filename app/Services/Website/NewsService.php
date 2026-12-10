<?php

namespace App\Services\Website;

use App\Models\NewsPost;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class NewsService
{
    private const FIELDS = ['title', 'title_bn', 'body', 'body_bn', 'meta_title', 'meta_description'];

    public function __construct(
        private readonly PublicImages $images,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, NewsPost>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = NewsPost::query()
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('title', 'like', "%$term%")->orWhere('title_bn', 'like', "%$term%")));

        $published = $filters['is_published'] ?? null;

        if ($published !== null && $published !== '') {
            $query->where('is_published', filter_var($published, FILTER_VALIDATE_BOOLEAN));
        }

        return $query->latest('id')->paginate($perPage);
    }

    public function find(int $id): NewsPost
    {
        return NewsPost::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $image, User $actor): NewsPost
    {
        $post = NewsPost::query()->create($this->fields($data) + [
            'slug' => ! empty($data['slug']) ? (string) $data['slug'] : $this->freeSlug((string) $data['title']),
            'image_path' => $image !== null ? $this->images->store($image, 'news') : null,
            'created_by' => $actor->id,
        ]);

        $this->logger->log('website', 'news_created', $post, "Created news #{$post->id}");

        return $this->find($post->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(NewsPost $post, array $data, ?UploadedFile $image): NewsPost
    {
        $old = $post->image_path;
        $post->fill($this->fields($data));

        if (! empty($data['slug'])) {
            $post->slug = (string) $data['slug'];
        }

        if ($image !== null) {
            $post->image_path = $this->images->store($image, 'news');
        } elseif (filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $post->image_path = null;
        }

        $post->save();

        if ($old !== $post->image_path) {
            $this->images->delete($old);
        }

        $this->logger->log('website', 'news_updated', $post, "Updated news #{$post->id}");

        return $this->find($post->id);
    }

    public function delete(NewsPost $post): void
    {
        $post->delete();

        $this->logger->log('website', 'news_deleted', $post, "Deleted news #{$post->id}");
    }

    public function setPublished(NewsPost $post, bool $published): NewsPost
    {
        $post->forceFill([
            'is_published' => $published,
            'published_at' => $published ? ($post->published_at ?? now()) : null,
        ])->save();

        $this->logger->log('website', $published ? 'news_published' : 'news_unpublished', $post, ($published ? 'Published' : 'Unpublished')." news #{$post->id}");

        return $this->find($post->id);
    }

    /**
     * A slug from the English title; a title without Latin letters gets a random one.
     */
    private function freeSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 200, '');
        $base = $base !== '' ? $base : 'news-'.Str::lower(Str::random(8));
        $slug = $base;

        for ($suffix = 2; NewsPost::query()->withTrashed()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "$base-$suffix";
        }

        return $slug;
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
