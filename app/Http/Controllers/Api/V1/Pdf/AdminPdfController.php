<?php

namespace App\Http\Controllers\Api\V1\Pdf;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Certificates\CertificateService;
use App\Services\Certificates\IdCardService;
use App\Services\Fees\InvoiceService;
use App\Services\Fees\PaymentService;
use App\Services\Pdf\DocumentPdfs;
use App\Services\Results\ResultService;
use App\Services\Salary\SalarySheetService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminPdfController extends Controller
{
    public function __construct(private readonly DocumentPdfs $documents) {}

    public function marksheet(ResultService $results, int $id): Response
    {
        return $this->documents->marksheet($results->find($id));
    }

    public function certificate(CertificateService $certificates, int $id): Response
    {
        return $this->documents->certificate($certificates->find($id));
    }

    public function receipt(PaymentService $payments, int $id): Response
    {
        return $this->documents->receipt($payments->find($id));
    }

    public function invoice(InvoiceService $invoices, int $id): Response
    {
        return $this->documents->invoice($invoices->find($id));
    }

    public function payslip(SalarySheetService $sheets, int $id): Response
    {
        return $this->documents->payslip($sheets->find($id));
    }

    public function studentCards(Request $request, IdCardService $idCards): Response
    {
        // Same rules as the JSON endpoint (Admin\Certificates\CertificateController::studentCards).
        $data = $request->validate([
            'section_id' => ['required_without:student_id', 'integer'],
            'student_id' => ['required_without:section_id', 'integer', 'exists:students,id,deleted_at,NULL'],
        ]);

        $cards = isset($data['student_id'])
            ? [$idCards->student(Student::query()->findOrFail((int) $data['student_id']))]
            : $idCards->section((int) $data['section_id']);

        return $this->documents->idCards($cards, 'student', 'id-cards-students');
    }

    public function teacherCards(Request $request, IdCardService $idCards): Response
    {
        $data = $request->validate(['teacher_id' => ['nullable', 'integer']]);
        $cards = $idCards->teachers(isset($data['teacher_id']) ? (int) $data['teacher_id'] : null);

        return $this->documents->idCards($cards, 'teacher', 'id-cards-teachers');
    }
}
