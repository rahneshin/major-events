<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use App\Services\Knowledge\Contracts\DocumentExtractor;

/** پیاده‌سازی پیش‌فرض: استخراج داخل Laravel بر اساس پسوند فایل */
final class LocalDocumentExtractor implements DocumentExtractor
{
    public function extract(string $absolutePath, string $extension): ExtractedDocument
    {
        return match (strtolower($extension)) {
            'docx' => (new DocxExtractor)->extract($absolutePath),
            'pptx' => (new PptxExtractor)->extract($absolutePath),
            'xlsx' => (new XlsxExtractor)->extract($absolutePath),
            'pdf' => (new PdfExtractor)->extract($absolutePath),
            'txt', 'md' => (new PlainTextExtractor)->extract($absolutePath, strtolower($extension)),
            default => throw new ExtractionException(__('knowledge.errors.unsupported_type')),
        };
    }
}
