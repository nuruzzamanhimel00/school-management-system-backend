<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Certificates\CertificateResource;
use App\Http\Resources\Certificates\StudentDocumentResource;
use App\Http\Resources\Results\InstitutionBrief;
use App\Models\Document;
use App\Services\Certificates\CertificateService;
use App\Services\Certificates\IdCardService;
use App\Services\Documents\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The student's own certificates, ID card and uploaded documents.
 */
class CertificateController extends StudentPanelController
{
    public function __construct(
        private readonly CertificateService $certificates,
        private readonly IdCardService $idCards,
        private readonly DocumentService $documents,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return CertificateResource::collection($this->certificates->issuedTo($this->student($request)));
    }

    public function show(Request $request, int $id): CertificateResource
    {
        return new CertificateResource($this->certificates->issuedOne($this->student($request), $id));
    }

    public function idCard(Request $request): JsonResponse
    {
        return response()->json(['data' => ['institution' => InstitutionBrief::make(), 'cards' => [$this->idCards->student($this->student($request))]]]);
    }

    public function documents(Request $request): AnonymousResourceCollection
    {
        return StudentDocumentResource::collection($this->student($request)->documents()->latest('id')->get());
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        /** @var Document $document */
        $document = $this->student($request)->documents()->findOrFail($id);

        return $this->documents->download($document);
    }
}
