<?php

namespace App\Http\Controllers\Api\V1\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\CmsPageRequest;
use App\Http\Resources\Cms\CmsPageResource;
use App\Http\Resources\Cms\CmsPageSummaryResource;
use App\Services\Cms\CmsPageService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CmsPageController extends Controller
{
    public function __construct(private readonly CmsPageService $pages) {}

    public function index(): AnonymousResourceCollection
    {
        return CmsPageSummaryResource::collection($this->pages->list());
    }

    public function show(string $slug): CmsPageResource
    {
        return new CmsPageResource($this->pages->find($slug));
    }

    public function update(CmsPageRequest $request, string $slug): CmsPageResource
    {
        // validated() keeps the uploaded files, so the service gets one array.
        return new CmsPageResource($this->pages->update($request->page(), $request->validated()));
    }
}
