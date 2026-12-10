<?php

namespace App\Http\Controllers\Api\V1\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ExpenseRequest;
use App\Http\Resources\Finance\ExpenseResource;
use App\Models\User;
use App\Services\Finance\ExpenseService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);
        $filters = is_array($filters) ? $filters : [];
        $search = $request->string('search')->toString() ?: null;

        return ExpenseResource::collection($this->expenses->paginate($filters, $search, Pagination::perPage($request)))
            ->additional(['meta' => ['total_amount' => $this->expenses->total($filters, $search)]]);
    }

    public function show(int $id): ExpenseResource
    {
        return new ExpenseResource($this->expenses->find($id));
    }

    public function store(ExpenseRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return (new ExpenseResource($this->expenses->create($request->validated(), $actor)))->response()->setStatusCode(201);
    }

    public function update(ExpenseRequest $request, int $id): ExpenseResource
    {
        return new ExpenseResource($this->expenses->update($this->expenses->find($id), $request->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->expenses->delete($this->expenses->find($id));

        return response()->noContent();
    }
}
