<?php

namespace App\Http\Controllers\Api\V1\Admin\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\NewsRequest;
use App\Http\Resources\Website\NewsResource;
use App\Models\User;
use App\Services\Website\NewsService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NewsController extends Controller
{
    public function __construct(private readonly NewsService $news) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return NewsResource::collection($this->news->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): NewsResource
    {
        return new NewsResource($this->news->find($id));
    }

    public function store(NewsRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $post = $this->news->create($request->validated(), $request->file('image'), $actor);

        return (new NewsResource($post))->response()->setStatusCode(201);
    }

    public function update(NewsRequest $request, int $id): NewsResource
    {
        return new NewsResource($this->news->update($this->news->find($id), $request->validated(), $request->file('image')));
    }

    public function destroy(int $id): Response
    {
        $this->news->delete($this->news->find($id));

        return response()->noContent();
    }

    public function publish(int $id): NewsResource
    {
        return new NewsResource($this->news->setPublished($this->news->find($id), true));
    }

    public function unpublish(int $id): NewsResource
    {
        return new NewsResource($this->news->setPublished($this->news->find($id), false));
    }
}
