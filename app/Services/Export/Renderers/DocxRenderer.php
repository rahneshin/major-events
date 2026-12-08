<?php

declare(strict_types=1);

namespace App\Services\Export\Renderers;

use App\Support\Export\Report;
use App\Support\Export\ReportSection;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Step 14 — Word با PhpWord: جهت راست‌به‌چپ (bidi) برای پاراگراف و جدول، فونت Tahoma
 * (روی ویندوز/مک موجود است و فارسی را درست نشان می‌دهد)، هدر با لوگو و شماره‌ی صفحه.
 */
class DocxRenderer implements ReportRenderer
{
    private const FONT = 'Tahoma';

    // A4 با حاشیه‌ی ۱۲۷۰ (≈ ۲٫۲ سانتی) هر طرف، بر حسب twip
    private const PORTRAIT_WIDTH = 9366;

    private const LANDSCAPE_WIDTH = 14298;

    public function render(Report $report): string
    {
        // متن‌های حاوی & < > نباید XML را بشکنند
        Settings::setOutputEscapingEnabled(true);

        $landscape = $report->orientation === 'landscape';
        $contentWidth = $landscape ? self::LANDSCAPE_WIDTH : self::PORTRAIT_WIDTH;

        $word = new PhpWord;
        $word->setDefaultFontName(self::FONT);
        $word->setDefaultFontSize(10);
        $word->getDocInfo()->setTitle($report->title . ' — ' . $report->subtitle);
        $word->getDocInfo()->setCreator((string) config('app.name', 'Major Events'));

        $word->addTableStyle('exportTable', [
            'borderSize' => 6,
            'borderColor' => 'B9C7D6',
            'cellMargin' => 60,
            'bidiVisual' => true,
        ]);

        $section = $word->addSection([
            'orientation' => $landscape ? 'landscape' : 'portrait',
            'marginLeft' => 1270,
            'marginRight' => 1270,
            'marginTop' => 1134,
            'marginBottom' => 1134,
        ]);

        $header = $section->addHeader();
        if ($report->hasLogo()) {
            $header->addImage((string) $report->logoPath, ['height' => 36]);
        }
        $header->addText($report->subtitle, $this->font(8, color: '777777'), $this->para());

        $footer = $section->addFooter();
        $footer->addPreserveText('{PAGE} / {NUMPAGES}', $this->font(8, color: '777777'), ['alignment' => Jc::CENTER]);

        $section->addText($report->title, $this->font(18, true, '0F3D5E'), $this->para());
        $section->addText(
            $report->subtitle . ($report->organizationName ? ' — ' . $report->organizationName : ''),
            $this->font(11, color: '5B6B7B'),
            $this->para(),
        );
        $section->addTextBreak(1);

        foreach ($report->meta as [$key, $value]) {
            $run = $section->addTextRun($this->para());
            $run->addText($key . ': ', $this->font(9, true, '5B6B7B'));
            $run->addText($value, $this->font(9));
        }

        foreach ($report->sections as $reportSection) {
            $this->writeSection($section, $reportSection, $contentWidth);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'docx');

        try {
            IOFactory::createWriter($word, 'Word2007')->save($tmp);

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    private function writeSection(Section $section, ReportSection $data, int $contentWidth): void
    {
        $section->addTextBreak(1);
        $section->addText($data->title, $this->font(13, true, '0F3D5E'), $this->para());

        if ($data->columns !== [] && $data->rows !== []) {
            $table = $section->addTable('exportTable');
            $cellWidth = intdiv($contentWidth, max(1, count($data->columns)));

            $table->addRow(null, ['tblHeader' => true]);
            foreach ($data->columns as $label) {
                $cell = $table->addCell($cellWidth, ['bgColor' => 'E8EEF5', 'valign' => 'center']);
                $cell->addText($label, $this->font(9, true, '0F3D5E'), $this->para());
            }

            foreach ($data->rows as $row) {
                $table->addRow();
                foreach (array_values($row) as $cell) {
                    $table->addCell($cellWidth)->addText(ReportSection::text($cell), $this->font(9), $this->para());
                }
            }
        }

        if ($data->note !== null) {
            $section->addText($data->note, $this->font(9, color: '6B7280'), $this->para());
        }
    }

    /** @return array<string, mixed> */
    private function font(int $size, bool $bold = false, string $color = '1F2937'): array
    {
        return ['name' => self::FONT, 'size' => $size, 'bold' => $bold, 'color' => $color, 'rtl' => true];
    }

    /** @return array<string, mixed> */
    private function para(): array
    {
        return ['bidi' => true, 'spaceAfter' => 40];
    }
}
