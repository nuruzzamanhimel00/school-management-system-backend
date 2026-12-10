<?php

namespace App\Http\Controllers\Api\V1\Pdf;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\ParentPanel\ParentPanelController;
use App\Models\Payment;
use App\Services\Certificates\CertificateService;
use App\Services\Fees\InvoiceService;
use App\Services\Pdf\DocumentPdfs;
use App\Services\Results\ResultService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents of a linked child, with the same ownership rules as the JSON endpoints.
 */
class ParentPdfController extends ParentPanelController
{
    public function __construct(private readonly DocumentPdfs $documents) {}

    public function marksheet(Request $request, ResultService $results, int $child, int $id): Response
    {
        return $this->documents->marksheet($results->publishedOf($this->child($request, $child), $id));
    }

    public function certificate(Request $request, CertificateService $certificates, int $child, int $id): Response
    {
        return $this->documents->certificate($certificates->issuedOne($this->child($request, $child), $id));
    }

    public function receipt(Request $request, int $child, int $payment): Response
    {
        return $this->documents->receipt(Payment::query()->where('student_id', $this->child($request, $child)->id)
            ->where('status', '!=', PaymentStatus::Rejected)->findOrFail($payment));
    }

    public function invoice(Request $request, int $child, int $id): Response
    {
        return $this->documents->invoice(InvoiceService::listQuery()->with(['items.feeType', 'allocations.payment'])
            ->where('student_id', $this->child($request, $child)->id)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->findOrFail($id));
    }
}
