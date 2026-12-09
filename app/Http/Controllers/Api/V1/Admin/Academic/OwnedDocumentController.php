<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\UploadDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\User;
use App\Services\Documents\DocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Upload / delete / download of private files attached to one owner record (`/{owner}/{id}/documents`).
 */
abstract class OwnedDocumentController extends Controller
{
    public function __construct(protected readonly DocumentService $documents) {}

    abstract protected function owner(int $id): Model;

    public function store(UploadDocumentRequest $request, int $id): JsonResponse
    {
        $owner = $this->owner($id);
        /** @var User $actor */
        $actor = $request->user();

        $document = $this->documents->store(
            $owner,
            $request->file('file'),
            (string) ($request->validated('type') ?? 'other'),
            $request->validated('title'),
            $actor,
        );

        return (new DocumentResource($document))->response()->setStatusCode(201);
    }

    public function destroy(int $id, int $document): Response
    {
        $this->documents->delete($this->find($id, $document));

        return response()->noContent();
    }

    public function download(int $id, int $document): StreamedResponse
    {
        return $this->documents->download($this->find($id, $document));
    }

    private function find(int $id, int $document): Document
    {
        return $this->owner($id)->morphMany(Document::class, 'documentable')->findOrFail($document);
    }
}
