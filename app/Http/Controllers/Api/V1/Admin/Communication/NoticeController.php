<?php

namespace App\Http\Controllers\Api\V1\Admin\Communication;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notices\NoticeRequest;
use App\Http\Resources\Notices\NoticeResource;
use App\Models\User;
use App\Services\Notices\NoticeService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NoticeController extends Controller
{
    public function __construct(private readonly NoticeService $notices) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return NoticeResource::collection($this->notices->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function store(NoticeRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return (new NoticeResource($this->notices->create($request->validated(), $actor)))->response()->setStatusCode(201);
    }

    public function show(int $id): NoticeResource
    {
        return new NoticeResource($this->notices->find($id));
    }

    public function update(NoticeRequest $request, int $id): NoticeResource
    {
        return new NoticeResource($this->notices->update($this->notices->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->notices->delete($this->notices->find($id));

        return response()->noContent();
    }

    public function publish(int $id): NoticeResource
    {
        return new NoticeResource($this->notices->publish($this->notices->find($id)));
    }

    public function unpublish(int $id): NoticeResource
    {
        return new NoticeResource($this->notices->unpublish($this->notices->find($id)));
    }
}
