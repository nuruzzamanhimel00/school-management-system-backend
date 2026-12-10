<?php

namespace App\Http\Controllers\Api\V1\Learning\Concerns;

use App\Http\Requests\Academic\UploadDocumentRequest;
use App\Http\Requests\Learning\GradeSubmissionRequest;
use App\Http\Requests\Learning\HomeworkRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\Learning\HomeworkResource;
use App\Http\Resources\Learning\SubmissionResource;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Documents\DocumentService;
use App\Services\Learning\HomeworkService;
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
trait ManagesHomework
{
    abstract protected function actingTeacher(Request $request): ?Teacher;

    public function index(Request $request, HomeworkService $homework): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return HomeworkResource::collection($homework->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
            $this->actingTeacher($request),
        ));
    }

    public function store(HomeworkRequest $request, HomeworkService $homework): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return HomeworkResource::make($homework->create($request->validated(), $this->actingTeacher($request), $actor))->response()->setStatusCode(201);
    }

    public function show(Request $request, HomeworkService $homework, int $id): HomeworkResource
    {
        return HomeworkResource::make($homework->find($id, $this->actingTeacher($request)));
    }

    public function update(HomeworkRequest $request, HomeworkService $homework, int $id): HomeworkResource
    {
        $teacher = $this->actingTeacher($request);

        return HomeworkResource::make($homework->update($homework->find($id, $teacher), $request->validated(), $teacher));
    }

    public function destroy(Request $request, HomeworkService $homework, int $id): Response
    {
        $homework->delete($homework->find($id, $this->actingTeacher($request)));

        return response()->noContent();
    }

    public function storeDocument(UploadDocumentRequest $request, HomeworkService $homework, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $record = $homework->find($id, $this->actingTeacher($request));

        return DocumentResource::make($homework->attach($record, $request->file('file'), $request->validated('title'), $actor))->response()->setStatusCode(201);
    }

    public function destroyDocument(Request $request, HomeworkService $homework, DocumentService $documents, int $id, int $document): Response
    {
        $documents->delete($homework->document($homework->find($id, $this->actingTeacher($request)), $document));

        return response()->noContent();
    }

    public function downloadDocument(Request $request, HomeworkService $homework, DocumentService $documents, int $id, int $document): StreamedResponse
    {
        return $documents->download($homework->document($homework->find($id, $this->actingTeacher($request)), $document));
    }

    public function submissions(Request $request, HomeworkService $homework, int $id): JsonResponse
    {
        return response()->json(['data' => $homework->submissions($homework->find($id, $this->actingTeacher($request)))]);
    }

    public function grade(GradeSubmissionRequest $request, HomeworkService $homework, int $id, int $submission): SubmissionResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $record = $homework->find($id, $this->actingTeacher($request));

        return SubmissionResource::make($homework->grade($record, $homework->submission($record, $submission), $request->validated(), $actor));
    }

    public function downloadSubmissionDocument(Request $request, HomeworkService $homework, DocumentService $documents, int $id, int $submission, int $document): StreamedResponse
    {
        $record = $homework->submission($homework->find($id, $this->actingTeacher($request)), $submission);

        return $documents->download($record->documents()->findOrFail($document));
    }
}
