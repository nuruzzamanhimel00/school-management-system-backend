<?php

namespace App\Http\Controllers\Api\V1\OnlineExams\Concerns;

use App\Http\Requests\OnlineExams\LiveClassRequest;
use App\Http\Resources\OnlineExams\LiveClassResource;
use App\Models\Teacher;
use App\Models\User;
use App\Services\OnlineExams\LiveClassService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Shared by the admin and teacher panels. `actingTeacher()` is null for admins.
 */
trait ManagesLiveClasses
{
    abstract protected function actingTeacher(Request $request): ?Teacher;

    public function index(Request $request, LiveClassService $classes): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return LiveClassResource::collection($classes->paginate(
            is_array($filters) ? $filters : [],
            Pagination::perPage($request),
            $this->actingTeacher($request),
        ));
    }

    public function store(LiveClassRequest $request, LiveClassService $classes): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return LiveClassResource::make($classes->create($request->validated(), $this->actingTeacher($request), $actor))->response()->setStatusCode(201);
    }

    public function show(Request $request, LiveClassService $classes, int $id): LiveClassResource
    {
        return LiveClassResource::make($classes->find($id, $this->actingTeacher($request)));
    }

    public function update(LiveClassRequest $request, LiveClassService $classes, int $id): LiveClassResource
    {
        $teacher = $this->actingTeacher($request);

        return LiveClassResource::make($classes->update($classes->find($id, $teacher), $request->validated(), $teacher));
    }

    public function destroy(Request $request, LiveClassService $classes, int $id): Response
    {
        $classes->delete($classes->find($id, $this->actingTeacher($request)));

        return response()->noContent();
    }
}
