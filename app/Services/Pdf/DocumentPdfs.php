<?php

namespace App\Services\Pdf;

use App\Http\Resources\Certificates\CertificateResource;
use App\Http\Resources\Fees\FeeViews;
use App\Http\Resources\Fees\InvoiceResource;
use App\Http\Resources\Results\InstitutionBrief;
use App\Http\Resources\Results\MarksheetResource;
use App\Http\Resources\Salary\PayslipResource;
use App\Models\Certificate;
use App\Models\ExamResult;
use App\Models\FeeInvoice;
use App\Models\Payment;
use App\Models\SalarySheet;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\InstitutionBranding;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The printable documents (docs/api-spec.md §3F.5). The data comes from the same resources the JSON endpoints
 * return, so a PDF never shows more than its JSON counterpart; ownership is checked by the caller.
 */
class DocumentPdfs
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly FeeViews $feeViews,
        private readonly InstitutionBranding $branding,
    ) {}

    public function marksheet(ExamResult $result): Response
    {
        $data = $this->data(new MarksheetResource($result));

        return $this->pdf('pdf.marksheet', ['data' => $data], 'marksheet-'.$data['student']['student_uid'].'-'.$result->id);
    }

    public function certificate(Certificate $certificate): Response
    {
        $data = $this->data(new CertificateResource($certificate));

        // The website's logo: the uploaded one, else the built-in picture (the emblem alone for the watermark).
        $logo = $this->branding->path('logo') ?? $this->branding->url('logo');

        return $this->pdf('pdf.certificate', [
            'data' => $data,
            'logo' => $logo ?? resource_path('branding/logo-lockup.svg'),
            'watermark' => $logo ?? resource_path('branding/logo-mark.svg'),
        ], 'certificate-'.$data['certificate_no'], ['orientation' => 'L', 'margin' => 8]);
    }

    /**
     * A money receipt exists only for an approved payment (FeeViews throws `payment_not_approved` otherwise).
     */
    public function receipt(Payment $payment): Response
    {
        $data = $this->normalize($this->feeViews->receipt($payment));

        return $this->pdf('pdf.receipt', ['data' => $data], 'receipt-'.($data['payment']['receipt_no'] ?? $payment->id));
    }

    public function invoice(FeeInvoice $invoice): Response
    {
        $data = $this->data(new InvoiceResource($invoice));

        return $this->pdf('pdf.invoice', ['data' => $data], 'invoice-'.$data['invoice_no']);
    }

    public function payslip(SalarySheet $sheet): Response
    {
        $data = $this->data(new PayslipResource($sheet));

        return $this->pdf('pdf.payslip', ['data' => $data], 'payslip-'.$data['teacher']['employee_id'].'-'.$data['month']);
    }

    /**
     * @param  list<array<string, mixed>>  $cards  as returned by IdCardService
     * @param  'student'|'teacher'  $kind
     */
    public function idCards(array $cards, string $kind, string $fileName): Response
    {
        return $this->pdf('pdf.id-cards', [
            'cards' => $this->normalize($cards),
            'kind' => $kind,
            'photos' => $this->photos($cards, $kind),
        ], $fileName, ['margin' => 8]);
    }

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  array{orientation?: 'P'|'L', margin?: int}  $options
     */
    private function pdf(string $view, array $data, string $fileName, array $options = []): Response
    {
        $bytes = $this->renderer->render($view, $data + ['institution' => $this->normalize(InstitutionBrief::make())], $options);
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $fileName);

        return $this->renderer->download($bytes, $safe.'.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function data(JsonResource $resource): array
    {
        return $this->normalize($resource->resolve(request()));
    }

    /**
     * Turn nested resources, collections and enums into plain arrays and scalars.
     *
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function normalize(array $value): array
    {
        return json_decode((string) json_encode($value, JSON_THROW_ON_ERROR), true);
    }

    /**
     * Card photos as data URIs, read from local storage only (never fetched over the network) and downscaled
     * so that a whole section still renders.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return array<int, string>
     */
    private function photos(array $cards, string $kind): array
    {
        $ids = array_column($cards, 'id');
        $query = $kind === 'student' ? Student::query() : Teacher::query();
        $owners = $query->with('media')->whereKey($ids)->get();
        $photos = [];

        foreach ($owners as $owner) {
            $media = $owner->image();

            if ($media === null || ! Storage::disk($media->disk)->exists($media->getPathRelativeToRoot())) {
                continue;
            }

            $uri = $this->thumbnail((string) Storage::disk($media->disk)->get($media->getPathRelativeToRoot()));

            if ($uri !== null) {
                $photos[(int) $owner->id] = $uri;
            }
        }

        return $photos;
    }

    private function thumbnail(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $scaled = imagesx($image) > 240 ? imagescale($image, 240) : $image;

        if ($scaled === false) {
            return null;
        }

        ob_start();
        imagejpeg($scaled, null, 82);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }
}
