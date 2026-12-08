<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Contracts;

use App\Services\Knowledge\Extraction\ExtractedDocument;
use App\Services\Knowledge\Extraction\ExtractionException;

/**
 * قرارداد استخراج متن. پیاده‌سازی پیش‌فرض داخل Laravel است؛
 * در آینده می‌توان با سرویس بیرونی (مثلاً Python/FastAPI) جایگزین کرد، بدون تغییر در بقیه‌ی کد.
 */
interface DocumentExtractor
{
    /**
     * @param  string  $absolutePath  مسیر فایل محلی
     * @param  string  $extension  پسوند کوچک (pdf, pptx, docx, xlsx, txt, md)
     *
     * @throws ExtractionException
     */
    public function extract(string $absolutePath, string $extension): ExtractedDocument;
}
