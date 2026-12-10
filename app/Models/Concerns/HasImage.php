<?php

namespace App\Models\Concerns;

use App\Exceptions\DomainException;
use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One picture per record, kept by Media Library on the public disk under a random name (the uploaded name never
 * appears in a URL). Replacing or removing it deletes the old file; soft-deleted records keep theirs.
 * Eager load `media` when listing. Models using this implement Spatie\MediaLibrary\HasMedia.
 */
trait HasImage
{
    use InteractsWithMedia;

    public function imageCollection(): string
    {
        return 'photo';
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection($this->imageCollection())->singleFile()->useDisk('public');
    }

    /**
     * Replace the picture with an uploaded one. The record must already be saved.
     *
     * @throws DomainException
     */
    public function attachImage(UploadedFile $image): Media
    {
        try {
            $media = $this->addMedia($image)->usingFileName($image->hashName())->toMediaCollection($this->imageCollection());
        } catch (FileCannotBeAdded) {
            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        // A relation loaded before still holds the old picture.
        $this->unsetRelation('media');

        return $media;
    }

    public function removeImage(): void
    {
        $this->clearMediaCollection($this->imageCollection());
    }

    public function image(): ?Media
    {
        return $this->getFirstMedia($this->imageCollection());
    }

    public function imageUrl(): ?string
    {
        return $this->image()?->getUrl();
    }
}
