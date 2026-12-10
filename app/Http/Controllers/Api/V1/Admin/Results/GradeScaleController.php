<?php

namespace App\Http\Controllers\Api\V1\Admin\Results;

use App\Http\Controllers\Controller;
use App\Http\Requests\Results\GradeScaleRequest;
use App\Http\Resources\Results\GradeScaleResource;
use App\Services\Results\GradeScaleService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class GradeScaleController extends Controller
{
    public function __construct(private readonly GradeScaleService $scales) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return GradeScaleResource::collection($this->scales->paginate($request->string('search')->toString() ?: null, Pagination::perPage($request)));
    }

    public function show(int $id): GradeScaleResource
    {
        return new GradeScaleResource($this->scales->find($id));
    }

    public function store(GradeScaleRequest $request): JsonResponse
    {
        return (new GradeScaleResource($this->scales->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(GradeScaleRequest $request, int $id): GradeScaleResource
    {
        return new GradeScaleResource($this->scales->update($this->scales->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->scales->delete($this->scales->find($id));

        return response()->noContent();
    }
}
