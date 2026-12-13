<?php

namespace App\Services\Cms;

use App\Enums\CmsMenuLocation;
use App\Http\Resources\Cms\PublicCmsPageResource;
use App\Models\CmsPage;
use Illuminate\Http\Request;

/**
 * Read side for the public website: every page plus both menus in one payload. Nothing here is private.
 */
class CmsPublicService
{
    public function __construct(private readonly CmsMenuService $menus) {}

    /**
     * @return array{pages: object, menus: array<string, list<array<string, mixed>>>}
     */
    public function payload(Request $request): array
    {
        $pages = CmsPage::query()->with(['media', 'contents.media'])->orderBy('sort_order')->orderBy('id')->get();
        $hidden = $pages->where('is_active', false)->map(fn (CmsPage $page): string => $page->slug)->values()->all();

        return [
            // An object even when empty, so the frontend can index it by slug.
            'pages' => (object) $pages->mapWithKeys(
                fn (CmsPage $page): array => [$page->slug => (new PublicCmsPageResource($page))->resolve($request)],
            )->all(),
            'menus' => [
                'header' => $this->menus->publicTree(CmsMenuLocation::Header, $hidden),
                'footer' => $this->menus->publicTree(CmsMenuLocation::Footer, $hidden),
            ],
        ];
    }
}
