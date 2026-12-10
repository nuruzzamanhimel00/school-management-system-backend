<?php

namespace App\Http\Controllers\Api\V1\Admin\Certificates;

use App\Http\Controllers\Controller;
use App\Http\Requests\Certificates\CertificateTemplateRequest;
use App\Http\Resources\Certificates\CertificateTemplateResource;
use App\Services\Certificates\CertificatePlaceholders;
use App\Services\Certificates\CertificateTemplateService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CertificateTemplateController extends Controller
{
    public function __construct(private readonly CertificateTemplateService $templates) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return CertificateTemplateResource::collection($this->templates->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function placeholders(): JsonResponse
    {
        return response()->json(['data' => CertificatePlaceholders::all()]);
    }

    public function show(int $id): CertificateTemplateResource
    {
        return new CertificateTemplateResource($this->templates->find($id));
    }

    public function store(CertificateTemplateRequest $request): JsonResponse
    {
        return (new CertificateTemplateResource($this->templates->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(CertificateTemplateRequest $request, int $id): CertificateTemplateResource
    {
        return new CertificateTemplateResource($this->templates->update($this->templates->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->templates->delete($this->templates->find($id));

        return response()->noContent();
    }
}
