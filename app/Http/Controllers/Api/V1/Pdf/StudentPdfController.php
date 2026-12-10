<?php

namespace App\Http\Controllers\Api\V1\Pdf;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Api\V1\StudentPanelController;
use App\Models\Payment;
use App\Services\Certificates\CertificateService;
use App\Services\Certificates\IdCardService;
use App\Services\Fees\InvoiceService;
use App\Services\Pdf\DocumentPdfs;
use App\Services\Results\ResultService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The signed-in student's own documents, with the same ownership rules as the JSON endpoints.
 */
class StudentPdfController extends StudentPanelController
{
    public function __construct(private readonly DocumentPdfs $documents) {}

    public function marksheet(Request $request, ResultService $results, int $id): Response
    {
        return $this->documents->marksheet($results->publishedOf($this->student($request), $id));
    }

    public function certificate(Request $request, CertificateService $certificates, int $id): Response
    {
        return $this->documents->certificate($certificates->issuedOne($this->student($request), $id));
    }

    public function receipt(Request $request, int $payment): Response
    {
        return $this->documents->receipt(Payment::query()->where('student_id', $this->student($request)->id)
            ->where('status', '!=', PaymentStatus::Rejected)->findOrFail($payment));
    }

    public function invoice(Request $request, int $id): Response
    {
        return $this->documents->invoice(InvoiceService::listQuery()->with(['items.feeType', 'allocations.payment'])
            ->where('student_id', $this->student($request)->id)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->findOrFail($id));
    }

    public function idCard(Request $request, IdCardService $idCards): Response
    {
        return $this->documents->idCards([$idCards->student($this->student($request))], 'student', 'id-card');
    }
}
