<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Resources\Events\SchoolEventResource;
use App\Http\Resources\PublicSite\PublicClassResource;
use App\Http\Resources\PublicSite\PublicNoticeResource;
use App\Http\Resources\PublicSite\PublicTeacherResource;
use App\Http\Resources\Website\AlbumResource;
use App\Http\Resources\Website\NewsResource;
use App\Http\Resources\Website\SectionResource;
use App\Models\WebsiteSection;
use App\Services\Documents\DocumentService;
use App\Services\PublicSite\PublicContentService;
use App\Services\Website\GalleryService;
use App\Support\Pagination;
use App\Support\SchoolPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public website content. No sign-in: everything returned here is visible to anyone.
 */
class ContentController extends Controller
{
    public function __construct(private readonly PublicContentService $content) {}

    public function site(Request $request): JsonResponse
    {
        $sections = $this->content->sections()
            ->mapWithKeys(fn (WebsiteSection $section): array => [$section->key => (new SectionResource($section))->resolve($request)]);

        return response()->json(['data' => [
            'institution' => $this->content->institution(),
            'seo' => $this->content->seo(),
            'school' => app(SchoolPreferences::class)->toArray(),
            // An object even when nothing is published yet.
            'sections' => (object) $sections->all(),
        ]]);
    }

    public function teachers(): AnonymousResourceCollection
    {
        return PublicTeacherResource::collection($this->content->teachers());
    }

    public function classes(): AnonymousResourceCollection
    {
        return PublicClassResource::collection($this->content->classes());
    }

    public function notices(Request $request): AnonymousResourceCollection
    {
        return PublicNoticeResource::collection($this->content->notices(
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function notice(int $id): PublicNoticeResource
    {
        return new PublicNoticeResource($this->content->notice($id));
    }

    public function noticeDocument(DocumentService $documents, int $id, int $document): StreamedResponse
    {
        return $documents->download($this->content->noticeDocument($id, $document));
    }

    public function news(Request $request): AnonymousResourceCollection
    {
        return NewsResource::collection($this->content->news(Pagination::perPage($request)));
    }

    public function newsPost(string $slug): NewsResource
    {
        return new NewsResource($this->content->newsBySlug($slug));
    }

    public function events(Request $request): AnonymousResourceCollection
    {
        return SchoolEventResource::collection($this->content->events(
            $request->string('when')->toString(),
            Pagination::perPage($request),
        ));
    }

    public function event(int $id): SchoolEventResource
    {
        return new SchoolEventResource($this->content->event($id));
    }

    public function gallery(Request $request, GalleryService $gallery): AnonymousResourceCollection
    {
        return AlbumResource::collection($gallery->paginate(null, Pagination::perPage($request), publishedOnly: true));
    }

    public function album(GalleryService $gallery, int $id): AlbumResource
    {
        return new AlbumResource($gallery->find($id, publishedOnly: true));
    }
}
