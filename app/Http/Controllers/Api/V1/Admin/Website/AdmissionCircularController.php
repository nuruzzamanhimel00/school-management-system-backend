<?php

namespace App\Http\Controllers\Api\V1\Admin\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\AdmissionCircularRequest;
use App\Http\Resources\Website\AdmissionCircularResource;
use App\Services\Website\AdmissionCircularService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AdmissionCircularController extends Controller
{
    public function __construct(private readonly AdmissionCircularService $circulars) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return AdmissionCircularResource::collection($this->circulars->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): AdmissionCircularResource
    {
        return new AdmissionCircularResource($this->circulars->find($id));
    }

    public function store(AdmissionCircularRequest $request): JsonResponse
    {
        return (new AdmissionCircularResource($this->circulars->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(AdmissionCircularRequest $request, int $id): AdmissionCircularResource
    {
        $circular = $this->circulars->update($this->circulars->find($id), $request->validated());

        return new AdmissionCircularResource($circular);
    }

    public function destroy(int $id): Response
    {
        $this->circulars->delete($this->circulars->find($id));

        return response()->noContent();
    }
}
