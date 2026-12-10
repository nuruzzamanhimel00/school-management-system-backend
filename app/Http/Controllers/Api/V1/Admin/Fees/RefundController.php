<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fees\PayRefundRequest;
use App\Http\Requests\Fees\ReasonRequest;
use App\Http\Requests\Fees\RefundRequest;
use App\Http\Resources\Fees\RefundResource;
use App\Services\Fees\RefundService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refunds) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return RefundResource::collection($this->refunds->paginate((array) $request->input('filter', []), Pagination::perPage($request)));
    }

    public function store(RefundRequest $request): JsonResponse
    {
        return (new RefundResource($this->refunds->request($request->validated(), $request->user())))->response()->setStatusCode(201);
    }

    public function approve(Request $request, int $id): RefundResource
    {
        return new RefundResource($this->refunds->approve($id, $request->user()));
    }

    public function reject(ReasonRequest $request, int $id): RefundResource
    {
        return new RefundResource($this->refunds->reject($id, $request->validated()['reason']));
    }

    public function pay(PayRefundRequest $request, int $id): RefundResource
    {
        return new RefundResource($this->refunds->pay($id, $request->validated()['refunded_at'] ?? null));
    }
}
