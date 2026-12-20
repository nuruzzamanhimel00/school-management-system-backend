<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every PDF of the system is produced here (mPDF, because it shapes Bengali correctly). Views are plain
 * Blade templates under resources/views/pdf with inline <style>; escape all data with {{ }}.
 */
class PdfRenderer
{
    /**
     * Render a Blade view to PDF bytes.
     *
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     * @param  array{orientation?: 'P'|'L', format?: string|array{0: float|int, 1: float|int}, margin?: int}  $options
     */
    public function render(string $view, array $data = [], array $options = []): string
    {
        return $this->renderHtml(view($view, $data)->render(), $options);
    }

    /**
     * @param  array{orientation?: 'P'|'L', format?: string|array{0: float|int, 1: float|int}, margin?: int}  $options
     */
    public function renderHtml(string $html, array $options = []): string
    {
        $this->raiseLimits($html);

        $temp = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($temp);

        $margin = $options['margin'] ?? 12;
        $config = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $options['format'] ?? 'A4',
            'orientation' => $options['orientation'] ?? 'P',
            'margin_left' => $margin,
            'margin_right' => $margin,
            'margin_top' => $margin,
            'margin_bottom' => $margin,
            'tempDir' => $temp,
            'fontDir' => [...$config['fontDir'], resource_path('fonts')],
            'fontdata' => $fonts['fontdata'] + [
                'hindsiliguri' => ['R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'hindsiliguri',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new BengaliLanguageToFont,
        ]);

        // A view asks for a watermark with `<watermarkimage>`; mPDF draws it only when this is on.
        $mpdf->showWatermarkImage = str_contains($html, '<watermarkimage ');

        $mpdf->WriteHTML($html);

        return (string) $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * mPDF refuses HTML longer than pcre.backtrack_limit (1 MB by default), which long report tables and
     * ID card photos exceed; large documents also need more memory than a normal request.
     */
    private function raiseLimits(string $html): void
    {
        if (strlen($html) >= (int) ini_get('pcre.backtrack_limit')) {
            ini_set('pcre.backtrack_limit', (string) (strlen($html) + 100000));
        }

        $limit = (string) ini_get('memory_limit');

        if ($limit !== '-1' && ini_parse_quantity($limit) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        // Only raise an existing limit: on the command line there is none, and setting one would stop long runs.
        $timeLimit = (int) ini_get('max_execution_time');

        if ($timeLimit > 0 && $timeLimit < 180) {
            set_time_limit(180);
        }
    }

    /**
     * An attachment response for PDF bytes. The file name must be ASCII.
     */
    public function download(string $bytes, string $fileName): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
