<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Http\Resources\Fees\FeeViews;
use App\Http\Resources\Fees\InvoiceResource;
use App\Models\Payment;
use App\Services\Fees\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The student's own invoices, payments and receipts.
 */
class FeeController extends StudentPanelController
{
    public function __construct(private readonly FeeViews $views) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->views->history($this->student($request), true)]);
    }

    public function invoice(Request $request, int $id): InvoiceResource
    {
        $invoice = InvoiceService::listQuery()->with(['items.feeType', 'allocations.payment'])
            ->where('student_id', $this->student($request)->id)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->findOrFail($id);

        return (new InvoiceResource($invoice))->forPanel();
    }

    public function receipt(Request $request, int $payment): JsonResponse
    {
        $own = Payment::query()->where('student_id', $this->student($request)->id)
            ->where('status', '!=', PaymentStatus::Rejected)->findOrFail($payment);

        return response()->json(['data' => $this->views->receipt($own)]);
    }
}
