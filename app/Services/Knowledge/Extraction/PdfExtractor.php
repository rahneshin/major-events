<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use App\Support\Knowledge\TextCleaner;
use Throwable;

/**
 * استخراج PDF با smalot/pdfparser (اختیاری؛ `composer require smalot/pdfparser`).
 * برای کیفیت بهتر/OCR از سرویس Python (HttpDocumentExtractor) استفاده کنید.
 */
final class PdfExtractor
{
    public function extract(string $path): ExtractedDocument
    {
        $parserClass = '\\Smalot\\PdfParser\\Parser';
        $configClass = '\\Smalot\\PdfParser\\Config';

        if (! class_exists($parserClass)) {
            throw new ExtractionException(__('knowledge.errors.pdf_parser_missing'));
        }

        try {
            $config = new $configClass;
            $config->setRetainImageContent(false);
            $pdf = (new $parserClass([], $config))->parseFile($path);
            $rawPages = $pdf->getPages();
        } catch (Throwable) {
            throw new ExtractionException(__('knowledge.errors.pdf_unreadable'));
        }

        $max = (int) config('knowledge.limits.max_pages', 3000);
        $pages = [];
        $empty = 0;

        foreach ($rawPages as $index => $page) {
            if ($index >= $max) {
                break;
            }

            try {
                $text = TextCleaner::clean((string) $page->getText());
                $error = null;
            } catch (Throwable) {
                $text = '';
                $error = 'page_unreadable';
            }

            if ($text === '') {
                $empty++;
            }

            $pages[] = new ExtractedPage($index + 1, 'page', null, null, $text, null, $error);
        }

        $warnings = [];
        if ($pages !== [] && $empty / count($pages) > 0.8) {
            $warnings[] = 'mostly_empty_pdf_needs_ocr';
        }

        return new ExtractedDocument($pages, [], $warnings);
    }
}
