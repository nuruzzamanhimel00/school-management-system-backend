<?php

namespace App\Http\Controllers\Api\V1\Admin\Events;

use App\Http\Controllers\Controller;
use App\Http\Requests\Events\AnnounceEventRequest;
use App\Http\Requests\Events\SchoolEventRequest;
use App\Http\Resources\Events\SchoolEventResource;
use App\Models\User;
use App\Services\Events\SchoolEventService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class EventController extends Controller
{
    public function __construct(private readonly SchoolEventService $events) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return SchoolEventResource::collection($this->events->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): SchoolEventResource
    {
        return new SchoolEventResource($this->events->find($id));
    }

    public function store(SchoolEventRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $event = $this->events->create($request->validated(), $request->file('image'), $actor);

        return (new SchoolEventResource($event))->response()->setStatusCode(201);
    }

    public function update(SchoolEventRequest $request, int $id): SchoolEventResource
    {
        return new SchoolEventResource($this->events->update($this->events->find($id), $request->validated(), $request->file('image')));
    }

    public function destroy(int $id): Response
    {
        $this->events->delete($this->events->find($id));

        return response()->noContent();
    }

    public function publish(int $id): SchoolEventResource
    {
        return new SchoolEventResource($this->events->setPublished($this->events->find($id), true));
    }

    public function unpublish(int $id): SchoolEventResource
    {
        return new SchoolEventResource($this->events->setPublished($this->events->find($id), false));
    }

    public function announce(AnnounceEventRequest $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $notice = $this->events->announce(
            $this->events->find($id),
            (string) $request->validated('audience'),
            $request->boolean('send_email'),
            $actor,
        );

        return response()->json(['data' => ['notice_id' => $notice->id]], 201);
    }
}
