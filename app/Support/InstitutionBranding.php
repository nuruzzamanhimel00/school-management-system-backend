<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;

/**
 * The pictures the office uploads in Settings → Institution: the logo and the browser tab icon (favicon).
 * Each is the picture of one settings row (institution / logo_file, institution / favicon_file) kept by
 * Media Library. Without an upload `url()` is null and every screen keeps its built-in default picture.
 */
class InstitutionBranding
{
    /** Asset name (URL segment) → settings key of the row that holds the picture. */
    public const ASSETS = ['logo' => 'logo_file', 'favicon' => 'favicon_file'];

    private const GROUP = 'institution';

    /**
     * Public URL of an uploaded picture, or null while the default is used.
     */
    public function url(string $asset): ?string
    {
        return $this->existing($asset)?->imageUrl();
    }

    /**
     * @return array{logo_url: string|null, favicon_url: string|null}
     */
    public function urls(): array
    {
        return ['logo_url' => $this->url('logo'), 'favicon_url' => $this->url('favicon')];
    }

    public function replace(string $asset, UploadedFile $file): void
    {
        Setting::query()->firstOrCreate(['group' => self::GROUP, 'key' => self::ASSETS[$asset]])->attachImage($file);
    }

    public function remove(string $asset): void
    {
        $this->existing($asset)?->removeImage();
    }

    private function existing(string $asset): ?Setting
    {
        return Setting::query()->where('group', self::GROUP)->where('key', self::ASSETS[$asset])->first();
    }
}
