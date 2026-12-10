<?php

namespace App\Http\Controllers\Api\V1\Admin\Engagement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Engagement\MeetingRequest;
use App\Http\Resources\Engagement\MeetingResource;
use App\Models\User;
use App\Services\Engagement\MeetingService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MeetingController extends Controller
{
    public function __construct(private readonly MeetingService $meetings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);
        $filters = is_array($filters) ? $filters : [];
        $filters['search'] = $request->string('search')->toString();

        return MeetingResource::collection($this->meetings->paginate($filters, Pagination::perPage($request)));
    }

    public function store(MeetingRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return (new MeetingResource($this->meetings->create($request->validated(), $actor)))->response()->setStatusCode(201);
    }

    public function show(int $id): MeetingResource
    {
        return new MeetingResource($this->meetings->find($id));
    }

    public function update(MeetingRequest $request, int $id): MeetingResource
    {
        return new MeetingResource($this->meetings->update($this->meetings->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->meetings->delete($this->meetings->find($id));

        return response()->noContent();
    }
}
