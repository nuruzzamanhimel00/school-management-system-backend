<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Certificates\CertificateResource;
use App\Services\Certificates\CertificateService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Certificates issued to the guardian's own children.
 */
class CertificateController extends ParentPanelController
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function index(Request $request, int $child): AnonymousResourceCollection
    {
        return CertificateResource::collection($this->certificates->issuedTo($this->child($request, $child)));
    }

    public function show(Request $request, int $child, int $id): CertificateResource
    {
        return new CertificateResource($this->certificates->issuedOne($this->child($request, $child), $id));
    }
}
