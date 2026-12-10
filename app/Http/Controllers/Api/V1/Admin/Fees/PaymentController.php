<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fees\PaymentRequest;
use App\Http\Requests\Fees\ReasonRequest;
use App\Http\Resources\Fees\FeeViews;
use App\Http\Resources\Fees\PaymentResource;
use App\Services\Fees\PaymentService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PaymentResource::collection($this->payments->paginate(
            (array) $request->input('filter', []),
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): PaymentResource
    {
        return new PaymentResource($this->payments->find($id));
    }

    public function store(PaymentRequest $request): JsonResponse
    {
        $approveNow = $request->boolean('approve_now');
        abort_if($approveNow && ! $request->user()->can('fees.payments.approve'), 403);

        $payment = $this->payments->create($request->validated(), $request->user(), $approveNow);

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    public function verify(Request $request, int $id): PaymentResource
    {
        return new PaymentResource($this->payments->verify($id, $request->user()));
    }

    public function approve(Request $request, int $id): PaymentResource
    {
        return new PaymentResource($this->payments->approve($id, $request->user()));
    }

    public function reject(ReasonRequest $request, int $id): PaymentResource
    {
        return new PaymentResource($this->payments->reject($id, $request->validated()['reason'], $request->user()));
    }

    public function receipt(FeeViews $views, int $id): JsonResponse
    {
        return response()->json(['data' => $views->receipt($this->payments->find($id))]);
    }
}
