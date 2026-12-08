<?php

declare(strict_types=1);

namespace App\Services\Export\Renderers;

use App\Support\Export\Report;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Step 14 — PDF فارسی/RTL با mPDF و فونت Vazirmatn (TTF تعبیه‌شده).
 *
 * mPDF با woff2 کار نمی‌کند؛ فایل‌های TTF در `resources/fonts/vazirmatn/ttf` هستند.
 * اگر فونت نبود، به DejaVu Sans (همراه mPDF؛ حروف عربی/فارسی را دارد) برمی‌گردد و لاگ می‌نویسد.
 */
class PdfRenderer implements ReportRenderer
{
    private const FONT = 'vazirmatn';

    public function render(Report $report): string
    {
        $fontDir = (string) config('exports.font_dir');
        $hasFont = is_file($fontDir . '/Vazirmatn-Regular.ttf') && is_file($fontDir . '/Vazirmatn-Bold.ttf');

        if (! $hasFont) {
            Log::warning('Export PDF: Vazirmatn TTF not found, falling back to DejaVu Sans.', ['dir' => $fontDir]);
        }

        $tempDir = (string) config('exports.temp_dir');
        File::ensureDirectoryExists($tempDir);

        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];

        if ($hasFont) {
            $fontDirs[] = $fontDir;
            $fontData[self::FONT] = [
                'R' => 'Vazirmatn-Regular.ttf',
                'B' => 'Vazirmatn-Bold.ttf',
                'useOTL' => 0xFF,
                'useKashida' => 75,
            ];
        }

        // جدول‌های بزرگ با regex پیش‌فرض PHP بدون این مقدار خطای pcre می‌دهند
        if ((int) ini_get('pcre.backtrack_limit') < 5_000_000) {
            ini_set('pcre.backtrack_limit', '5000000');
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $report->orientation === 'landscape' ? 'A4-L' : 'A4',
            'tempDir' => $tempDir,
            'fontDir' => $fontDirs,
            'fontdata' => $fontData,
            'default_font' => $hasFont ? self::FONT : 'dejavusans',
            'default_font_size' => 10,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 14,
            'margin_bottom' => 16,
            'margin_footer' => 6,
        ]);

        $mpdf->SetDirectionality('rtl');
        $mpdf->SetTitle($report->title . ' — ' . $report->subtitle);
        $mpdf->SetCreator((string) config('app.name', 'Major Events'));
        $mpdf->SetHTMLFooter(
            '<table width="100%" style="font-size:8pt;color:#777;"><tr>'
            . '<td width="50%" align="right">' . e($report->subtitle) . '</td>'
            . '<td width="50%" align="left">{PAGENO} / {nbpg}</td>'
            . '</tr></table>'
        );

        $mpdf->WriteHTML(view('exports.pdf-style')->render(), HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML(
            view('exports.pdf-header', ['report' => $report, 'logo' => $this->logoDataUri($report)])->render(),
            HTMLParserMode::HTML_BODY,
        );

        // هر بخش جداگانه نوشته می‌شود تا جدول‌های بزرگ یک‌جا در حافظه‌ی regex نیایند
        foreach ($report->sections as $section) {
            $mpdf->WriteHTML(
                view('exports.pdf-section', ['section' => $section])->render(),
                HTMLParserMode::HTML_BODY,
            );
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    private function logoDataUri(Report $report): ?string
    {
        if (! $report->hasLogo()) {
            return null;
        }

        $path = (string) $report->logoPath;
        $mime = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';
        $bytes = @file_get_contents($path);

        return $bytes === false ? null : 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }
}
