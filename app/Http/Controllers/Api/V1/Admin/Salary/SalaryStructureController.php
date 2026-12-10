<?php

namespace App\Http\Controllers\Api\V1\Admin\Salary;

use App\Http\Controllers\Controller;
use App\Http\Requests\Salary\SalaryStructureRequest;
use App\Http\Resources\Salary\SalaryStructureResource;
use App\Services\Salary\SalaryStructureService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SalaryStructureController extends Controller
{
    public function __construct(private readonly SalaryStructureService $structures) {}

    public function teachers(): JsonResponse
    {
        return response()->json(['data' => $this->structures->teacherOptions()]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return SalaryStructureResource::collection($this->structures->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): SalaryStructureResource
    {
        return new SalaryStructureResource($this->structures->find($id));
    }

    public function store(SalaryStructureRequest $request): JsonResponse
    {
        return (new SalaryStructureResource($this->structures->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SalaryStructureRequest $request, int $id): SalaryStructureResource
    {
        return new SalaryStructureResource($this->structures->update($this->structures->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->structures->delete($this->structures->find($id));

        return response()->noContent();
    }
}
