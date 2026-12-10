<?php

namespace App\Services\Website;

use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class GalleryService
{
    private const FIELDS = ['title', 'title_bn', 'is_published', 'sort_order'];

    public function __construct(
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @return LengthAwarePaginator<int, GalleryAlbum>
     */
    public function paginate(?string $search, int $perPage, bool $publishedOnly = false): LengthAwarePaginator
    {
        return GalleryAlbum::query()->with('cover.media')->withCount('photos')
            ->when($publishedOnly, fn (Builder $q) => $q->where('is_published', true))
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('title', 'like', "%$term%")->orWhere('title_bn', 'like', "%$term%")))
            ->orderBy('sort_order')->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id, bool $publishedOnly = false): GalleryAlbum
    {
        return GalleryAlbum::query()->with(['cover.media', 'photos.media'])->withCount('photos')
            ->when($publishedOnly, fn (Builder $q) => $q->where('is_published', true))
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): GalleryAlbum
    {
        $album = GalleryAlbum::query()->create($this->fields($data));

        $this->logger->log('website', 'album_created', $album, "Created album #{$album->id}");

        return $this->find($album->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(GalleryAlbum $album, array $data): GalleryAlbum
    {
        $album->fill($this->fields($data))->save();

        $this->logger->log('website', 'album_updated', $album, "Updated album #{$album->id}");

        return $this->find($album->id);
    }

    public function delete(GalleryAlbum $album): void
    {
        // The database removes the photo rows with the album, so their files are removed here.
        $photos = GalleryPhoto::query()->with('media')->where('gallery_album_id', $album->id)->get();
        $album->delete();

        foreach ($photos as $photo) {
            $photo->removeImage();
        }

        $this->logger->log('website', 'album_deleted', $album, "Deleted album #{$album->id}");
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function addPhotos(GalleryAlbum $album, array $files, ?string $caption): GalleryAlbum
    {
        /** @var list<Media> $stored */
        $stored = [];

        try {
            DB::transaction(function () use ($album, $files, $caption, &$stored): void {
                $order = (int) GalleryPhoto::query()->where('gallery_album_id', $album->id)->lockForUpdate()->max('sort_order');

                foreach ($files as $file) {
                    $photo = GalleryPhoto::query()->create(['gallery_album_id' => $album->id, 'caption' => $caption, 'sort_order' => ++$order]);

                    $stored[] = $photo->attachImage($file);
                }
            });
        } catch (\Throwable $exception) {
            // The rows are rolled back; the files are not.
            foreach ($stored as $media) {
                $media->delete();
            }

            throw $exception;
        }

        $this->logger->log('website', 'photos_added', $album, 'Added '.count($files)." photos to album #{$album->id}");

        return $this->find($album->id);
    }

    public function deletePhoto(GalleryAlbum $album, int $photoId): void
    {
        $photo = GalleryPhoto::query()->where('gallery_album_id', $album->id)->findOrFail($photoId);
        $photo->delete();

        $this->logger->log('website', 'photo_deleted', $album, "Deleted a photo of album #{$album->id}");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $fields = array_intersect_key($data, array_flip(self::FIELDS));

        if (array_key_exists('sort_order', $fields)) {
            $fields['sort_order'] = (int) $fields['sort_order'];
        }

        return $fields;
    }
}
