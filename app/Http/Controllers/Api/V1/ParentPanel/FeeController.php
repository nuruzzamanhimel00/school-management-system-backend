<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Resources\Fees\FeeViews;
use App\Http\Resources\Fees\InvoiceResource;
use App\Models\Payment;
use App\Services\Fees\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Invoices, payments and receipts of the guardian's own children.
 */
class FeeController extends ParentPanelController
{
    public function __construct(private readonly FeeViews $views) {}

    public function index(Request $request, int $child): JsonResponse
    {
        return response()->json(['data' => $this->views->history($this->child($request, $child), true)]);
    }

    public function invoice(Request $request, int $child, int $id): InvoiceResource
    {
        $invoice = InvoiceService::listQuery()->with(['items.feeType', 'allocations.payment'])
            ->where('student_id', $this->child($request, $child)->id)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->findOrFail($id);

        return (new InvoiceResource($invoice))->forPanel();
    }

    public function receipt(Request $request, int $child, int $payment): JsonResponse
    {
        $own = Payment::query()->where('student_id', $this->child($request, $child)->id)
            ->where('status', '!=', PaymentStatus::Rejected)->findOrFail($payment);

        return response()->json(['data' => $this->views->receipt($own)]);
    }
}
