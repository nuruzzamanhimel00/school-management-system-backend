<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Message;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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

    public function media(string $asset): ?Media
    {
        return $this->existing($asset)?->image();
    }

    /**
     * Local filesystem path to the uploaded picture when stored locally and readable, else null.
     */
    public function path(string $asset): ?string
    {
        $path = $this->media($asset)?->getPath();

        return $path !== null && is_file($path) ? $path : null;
    }

    /**
     * Source URI for the school logo in an HTML e-mail: embeds local files inline (CID) so mail clients
     * render the logo even in local environments, falling back to the public URL when stored remotely.
     * Without an upload the built-in default logo (same picture the website shows) is embedded instead.
     */
    public function emailLogoSrc(?Message $message = null): ?string
    {
        $path = $this->path('logo');

        if ($path !== null && $message !== null) {
            return $message->embed($path);
        }

        $url = $this->url('logo');

        if ($url === null && $message !== null && is_file($default = resource_path('branding/logo-default.png'))) {
            return $message->embed($default);
        }

        return $url;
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
