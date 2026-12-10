<?php

namespace App\Services\Website;

use App\Exceptions\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Website pictures live on the public disk (docs/trd.md §6); only validated image types reach here.
 */
class PublicImages
{
    public function store(UploadedFile $image, string $folder): string
    {
        $path = $image->store($folder, 'public');

        if ($path === false) {
            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        return $path !== null ? Storage::disk('public')->url($path) : null;
    }
}
