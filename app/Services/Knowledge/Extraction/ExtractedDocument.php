<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

final class ExtractedDocument
{
    /**
     * @param  list<ExtractedPage>  $pages
     * @param  array<string, mixed>  $meta  فراداده‌ی خوانده‌شده از فایل (فقط راهنما)
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $meta = [],
        public readonly array $warnings = [],
    ) {}
}
