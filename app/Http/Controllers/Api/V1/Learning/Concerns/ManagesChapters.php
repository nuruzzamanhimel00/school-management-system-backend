<?php

namespace App\Http\Controllers\Api\V1\Learning\Concerns;

use App\Http\Requests\Learning\ChapterRequest;
use App\Http\Requests\Learning\TopicRequest;
use App\Http\Resources\Learning\ChapterResource;
use App\Http\Resources\Learning\TopicResource;
use App\Models\Teacher;
use App\Services\Learning\ChapterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Shared by the admin and teacher panels. `actingTeacher()` is null for admins (everything) and the signed-in
 * teacher in the teacher panel (own records and assignments only).
 */
trait ManagesChapters
{
    abstract protected function actingTeacher(Request $request): ?Teacher;

    public function index(Request $request, ChapterService $chapters): AnonymousResourceCollection
    {
        $teacher = $this->actingTeacher($request);
        $presence = $teacher === null ? 'nullable' : 'required';
        $data = $request->validate(['school_class_id' => [$presence, 'integer'], 'subject_id' => [$presence, 'integer']]);

        return ChapterResource::collection($chapters->list(
            isset($data['school_class_id']) ? (int) $data['school_class_id'] : null,
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
            $teacher,
        ));
    }

    public function store(ChapterRequest $request, ChapterService $chapters): JsonResponse
    {
        return ChapterResource::make($chapters->create($request->validated(), $this->actingTeacher($request)))->response()->setStatusCode(201);
    }

    public function update(ChapterRequest $request, ChapterService $chapters, int $id): ChapterResource
    {
        return ChapterResource::make($chapters->update($chapters->find($id, $this->actingTeacher($request)), $request->validated()));
    }

    public function destroy(Request $request, ChapterService $chapters, int $id): Response
    {
        $chapters->delete($chapters->find($id, $this->actingTeacher($request)));

        return response()->noContent();
    }

    public function storeTopic(TopicRequest $request, ChapterService $chapters, int $id): JsonResponse
    {
        return TopicResource::make($chapters->addTopic($chapters->find($id, $this->actingTeacher($request)), $request->validated()))->response()->setStatusCode(201);
    }

    public function updateTopic(TopicRequest $request, ChapterService $chapters, int $id): TopicResource
    {
        return TopicResource::make($chapters->updateTopic($chapters->findTopic($id, $this->actingTeacher($request)), $request->validated()));
    }

    public function destroyTopic(Request $request, ChapterService $chapters, int $id): Response
    {
        $chapters->deleteTopic($chapters->findTopic($id, $this->actingTeacher($request)));

        return response()->noContent();
    }
}
