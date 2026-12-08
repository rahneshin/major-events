<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

final class XlsxExtractor
{
    public function extract(string $path): ExtractedDocument
    {
        // بررسی ایمنی zip پیش از بارگذاری با PhpSpreadsheet
        $package = new OoxmlPackage($path);
        $meta = $package->coreProperties();
        $package->close();

        $maxRows = (int) config('knowledge.limits.max_sheet_rows', 5000);
        $maxChars = (int) config('knowledge.limits.max_page_chars', 12000);
        $warnings = [];

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (Throwable) {
            throw new ExtractionException(__('knowledge.errors.unreadable_document'));
        }

        $builder = new SectionBuilder('sheet', $maxChars);

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if ($sheet->getSheetState() !== 'visible') {
                $warnings[] = 'hidden_sheet_skipped:' . $sheet->getTitle();

                continue;
            }

            $builder->start($sheet->getTitle());

            $highestRow = min($sheet->getHighestDataRow(), $maxRows);
            if ($highestRow < 1) {
                continue;
            }

            $range = 'A1:' . $sheet->getHighestDataColumn() . $highestRow;

            try {
                $rows = $sheet->rangeToArray($range, null, true, true, false);
            } catch (Throwable) {
                $rows = $sheet->rangeToArray($range, null, false, false, false);
            }

            foreach ($rows as $row) {
                $cells = [];
                foreach ($row as $cell) {
                    if ($cell === null || $cell === '') {
                        continue;
                    }
                    $cells[] = is_scalar($cell) ? trim((string) $cell) : '';
                }

                $cells = array_values(array_filter($cells, fn (string $c) => $c !== ''));
                if ($cells !== []) {
                    $builder->add(implode(' | ', $cells));
                }
            }

            if ($sheet->getHighestDataRow() > $maxRows) {
                $warnings[] = 'rows_truncated:' . $sheet->getTitle();
            }
        }

        $spreadsheet->disconnectWorksheets();

        return new ExtractedDocument($builder->finish(), $meta, $warnings);
    }
}
