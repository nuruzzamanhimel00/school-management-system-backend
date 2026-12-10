<?php

namespace App\Http\Controllers\Api\V1\Learning\Concerns;

use App\Http\Requests\Learning\LessonRequest;
use App\Http\Requests\Learning\MaterialRequest;
use App\Http\Resources\Learning\LessonResource;
use App\Http\Resources\Learning\MaterialResource;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Learning\LessonService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared by the admin and teacher panels. `actingTeacher()` is null for admins (everything) and the signed-in
 * teacher in the teacher panel (own records and assignments only).
 */
trait ManagesLessons
{
    abstract protected function actingTeacher(Request $request): ?Teacher;

    public function index(Request $request, LessonService $lessons): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return LessonResource::collection($lessons->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
            $this->actingTeacher($request),
        ));
    }

    public function store(LessonRequest $request, LessonService $lessons): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return LessonResource::make($lessons->create($request->validated(), $this->actingTeacher($request), $actor))->response()->setStatusCode(201);
    }

    public function show(Request $request, LessonService $lessons, int $id): LessonResource
    {
        return LessonResource::make($lessons->find($id, $this->actingTeacher($request)));
    }

    public function update(LessonRequest $request, LessonService $lessons, int $id): LessonResource
    {
        $teacher = $this->actingTeacher($request);

        return LessonResource::make($lessons->update($lessons->find($id, $teacher), $request->validated(), $teacher));
    }

    public function destroy(Request $request, LessonService $lessons, int $id): Response
    {
        $lessons->delete($lessons->find($id, $this->actingTeacher($request)));

        return response()->noContent();
    }

    public function progress(Request $request, LessonService $lessons, int $id): JsonResponse
    {
        return response()->json(['data' => $lessons->progress($lessons->find($id, $this->actingTeacher($request)))]);
    }

    public function storeMaterial(MaterialRequest $request, LessonService $lessons, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $lesson = $lessons->find($id, $this->actingTeacher($request));

        return MaterialResource::make($lessons->addMaterial($lesson, $request->validated(), $request->file('file'), $actor))->response()->setStatusCode(201);
    }

    public function destroyMaterial(Request $request, LessonService $lessons, int $id, int $material): Response
    {
        $lessons->deleteMaterial($lessons->material($lessons->find($id, $this->actingTeacher($request)), $material));

        return response()->noContent();
    }

    public function downloadMaterial(Request $request, LessonService $lessons, int $id, int $material): StreamedResponse
    {
        return $lessons->download($lessons->material($lessons->find($id, $this->actingTeacher($request)), $material));
    }
}
