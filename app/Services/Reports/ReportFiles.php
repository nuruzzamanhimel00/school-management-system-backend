<?php

namespace App\Services\Reports;

use App\Exceptions\DomainException;
use App\Exports\ReportExport;
use App\Http\Resources\Results\InstitutionBrief;
use App\Services\Pdf\PdfRenderer;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds a report and turns it into its downloadable forms.
 */
class ReportFiles
{
    private const MAX_PDF_ROWS = 2000;

    public function __construct(
        private readonly FilterOptions $options,
        private readonly PdfRenderer $renderer,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  validated filter values
     */
    public function build(ReportDefinition $definition, array $filters): ReportData
    {
        $table = ($definition->build)($filters);

        return new ReportData($definition->label(), $this->options->chosen($definition, $filters), $table['columns'], $table['rows'], $table['summary']);
    }

    public function pdf(ReportData $report, string $name): Response
    {
        if (count($report->rows) > self::MAX_PDF_ROWS) {
            throw new DomainException(__('reports.too_large', ['max' => self::MAX_PDF_ROWS]), 'report_too_large', 422);
        }

        $bytes = $this->renderer->render('pdf.report', ['report' => $report, 'institution' => InstitutionBrief::make()], [
            'orientation' => count($report->columns) > 6 ? 'L' : 'P',
            'margin' => 10,
        ]);

        return $this->renderer->download($bytes, $name.'-'.now()->format('Ymd').'.pdf');
    }

    public function excel(ReportData $report, string $name): Response
    {
        $file = $name.'-'.now()->format('Ymd').'.xlsx';

        return response(Excel::raw(new ReportExport($report), ExcelWriter::XLSX), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
