<?php

declare(strict_types=1);

namespace App\Services\Export\Renderers;

use App\Support\Export\Report;
use App\Support\Export\ReportSection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Step 14 — Excel با PhpSpreadsheet: یک شیت «گزارش» (عنوان و اطلاعات) + یک شیت برای هر بخش.
 * شیت‌ها راست‌به‌چپ‌اند؛ مقدارهای عددی (مبلغ) عدد واقعی‌اند و متن‌ها همیشه «رشته» (بدون فرمول‌شدن).
 */
class XlsxRenderer implements ReportRenderer
{
    public function render(Report $report): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle($report->title . ' — ' . $report->subtitle)->setCreator((string) config('app.name', 'Major Events'));
        $book->getDefaultStyle()->getFont()->setName('Tahoma')->setSize(10);

        $used = [];

        $cover = $book->getActiveSheet();
        $cover->setTitle($this->sheetTitle(__('export.sheet_cover'), $used));
        $this->writeCover($cover, $report);

        foreach ($report->sections as $section) {
            $sheet = $book->createSheet();
            $sheet->setTitle($this->sheetTitle($section->title, $used));
            $this->writeSection($sheet, $section);
        }

        $book->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');

        try {
            (new Xlsx($book))->save($tmp);
            $bytes = (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
            $book->disconnectWorksheets();
        }

        return $bytes;
    }

    private function writeCover(Worksheet $sheet, Report $report): void
    {
        $sheet->setRightToLeft(true);

        $this->setText($sheet, 'A1', $report->title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15);
        $this->setText($sheet, 'A2', $report->subtitle . ($report->organizationName ? ' — ' . $report->organizationName : ''));

        $row = 4;
        foreach ($report->meta as [$key, $value]) {
            $this->setText($sheet, 'A' . $row, (string) $key);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true);
            $this->setText($sheet, 'B' . $row, (string) $value);
            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(22);
        $sheet->getColumnDimension('B')->setWidth(60);
    }

    private function writeSection(Worksheet $sheet, ReportSection $section): void
    {
        $sheet->setRightToLeft(true);

        $this->setText($sheet, 'A1', $section->title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $columnCount = max(1, count($section->columns));
        $widths = array_fill(0, $columnCount, 10);

        $headerRow = 3;
        foreach ($section->columns as $index => $label) {
            $this->setText($sheet, Coordinate::stringFromColumnIndex($index + 1) . $headerRow, $label);
            $widths[$index] = max($widths[$index], mb_strlen($label) + 4);
        }

        if ($section->columns !== []) {
            $range = 'A' . $headerRow . ':' . Coordinate::stringFromColumnIndex($columnCount) . $headerRow;
            $sheet->getStyle($range)->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8EEF5']],
            ]);
            $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->freezePane('A' . ($headerRow + 1));
        }

        $rowNumber = $headerRow + 1;
        foreach ($section->rows as $row) {
            foreach (array_values($row) as $index => $cell) {
                $address = Coordinate::stringFromColumnIndex($index + 1) . $rowNumber;
                $isNumber = is_array($cell) && (is_int($cell['v'] ?? null) || is_float($cell['v'] ?? null));

                if ($isNumber && in_array($index, $section->numericColumns, true)) {
                    $sheet->setCellValueExplicit($address, $cell['v'], DataType::TYPE_NUMERIC);
                    $widths[$index] = max($widths[$index] ?? 10, 16);
                } else {
                    $text = ReportSection::text($cell);
                    $this->setText($sheet, $address, $text);
                    $widths[$index] = max($widths[$index] ?? 10, min(60, mb_strlen($text) + 3));
                }
            }
            $rowNumber++;
        }

        if ($section->rows !== []) {
            $body = 'A' . ($headerRow + 1) . ':' . Coordinate::stringFromColumnIndex($columnCount) . ($rowNumber - 1);
            $sheet->getStyle($body)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

            foreach ($section->numericColumns as $numericIndex) {
                $letter = Coordinate::stringFromColumnIndex($numericIndex + 1);
                $sheet->getStyle($letter . ($headerRow + 1) . ':' . $letter . ($rowNumber - 1))
                    ->getNumberFormat()->setFormatCode('#,##0.##');
            }
        }

        if ($section->note !== null) {
            $this->setText($sheet, 'A' . ($rowNumber + 1), $section->note);
            $sheet->getStyle('A' . ($rowNumber + 1))->getFont()->setItalic(true);
        }

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth((float) min(60, max(10, $width)));
        }
    }

    /** همیشه رشته‌ی صریح؛ مقداری که با = + - @ شروع شود هم فرمول نمی‌شود */
    private function setText(Worksheet $sheet, string $address, string $text): void
    {
        $sheet->setCellValueExplicit($address, $text, DataType::TYPE_STRING);
    }

    /**
     * نام شیت: حداکثر ۳۱ نویسه، بدون `[]:*?/\`، یکتا.
     *
     * @param  array<string, true>  $used
     */
    private function sheetTitle(string $title, array &$used): string
    {
        $clean = trim(preg_replace('/[\[\]\:\*\?\/\\\\]+/u', ' ', $title) ?? '');
        $clean = $clean === '' ? 'Sheet' : mb_substr($clean, 0, 28);

        $candidate = $clean;
        $counter = 2;
        while (isset($used[mb_strtolower($candidate)])) {
            $candidate = mb_substr($clean, 0, 26) . ' ' . $counter++;
        }

        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }
}
