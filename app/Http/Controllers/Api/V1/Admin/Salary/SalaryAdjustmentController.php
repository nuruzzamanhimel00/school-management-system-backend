<?php

namespace App\Http\Controllers\Api\V1\Admin\Salary;

use App\Http\Controllers\Controller;
use App\Http\Requests\Salary\BulkAdjustmentRequest;
use App\Http\Requests\Salary\SalaryAdjustmentRequest;
use App\Http\Resources\Salary\SalaryAdjustmentResource;
use App\Models\User;
use App\Services\Salary\SalaryAdjustmentService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SalaryAdjustmentController extends Controller
{
    public function __construct(private readonly SalaryAdjustmentService $adjustments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return SalaryAdjustmentResource::collection($this->adjustments->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function store(SalaryAdjustmentRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return (new SalaryAdjustmentResource($this->adjustments->create($request->validated(), $actor)))->response()->setStatusCode(201);
    }

    public function update(SalaryAdjustmentRequest $request, int $id): SalaryAdjustmentResource
    {
        return new SalaryAdjustmentResource($this->adjustments->update($this->adjustments->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->adjustments->delete($this->adjustments->find($id));

        return response()->noContent();
    }

    public function bulk(BulkAdjustmentRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{month: string, type: string, calc: string, value: int|float|string, reason?: string|null} $data */
        $data = $request->validated();

        return response()->json(['data' => $this->adjustments->bulk($data, $actor)], 201);
    }
}
