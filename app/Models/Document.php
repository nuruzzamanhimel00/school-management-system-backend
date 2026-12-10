<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * An attachment of some record. The file itself is a Media Library item on the private disk and is deleted
 * with this record.
 *
 * @property int $id
 * @property string $documentable_type
 * @property int $documentable_id
 * @property string $type
 * @property string $title
 * @property string $original_name
 * @property string|null $mime
 * @property int $size
 * @property int|null $uploaded_by
 */
#[Fillable(['documentable_type', 'documentable_id', 'type', 'title', 'original_name', 'mime', 'size', 'uploaded_by'])]
class Document extends Model implements HasMedia
{
    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    public const FILE = 'file';

    /** Not publicly served: files are only reachable through authorised download endpoints. */
    public const DISK = 'local';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::FILE)->useDisk(self::DISK)->singleFile();
    }

    /**
     * Disk and path (relative to the disk root) of the stored file; null when there is none.
     *
     * @return array{string, string}|null
     */
    public function storedFile(): ?array
    {
        $media = $this->getFirstMedia(self::FILE);

        return $media === null ? null : [$media->disk, $media->getPathRelativeToRoot()];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }
}
