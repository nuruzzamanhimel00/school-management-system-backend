<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fees\GenerateInvoiceRequest;
use App\Http\Requests\Fees\ReasonRequest;
use App\Http\Resources\Fees\InvoiceBriefResource;
use App\Http\Resources\Fees\InvoiceResource;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\InvoiceService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly InvoiceGenerator $generator,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return InvoiceBriefResource::collection($this->invoices->paginate(
            (array) $request->input('filter', []),
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function show(int $id): InvoiceResource
    {
        return new InvoiceResource($this->invoices->find($id));
    }

    public function preview(GenerateInvoiceRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->generator->preview($request->validated())]);
    }

    public function generate(GenerateInvoiceRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->generator->generate($request->validated(), $request->user())], 201);
    }

    public function cancel(ReasonRequest $request, int $id): InvoiceResource
    {
        return new InvoiceResource($this->invoices->cancel($id, $request->validated()['reason']));
    }

    public function waiveFine(ReasonRequest $request, int $id): InvoiceResource
    {
        return new InvoiceResource($this->invoices->waiveFine($id, $request->validated()['reason']));
    }
}
