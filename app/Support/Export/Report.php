<?php

declare(strict_types=1);

namespace App\Support\Export;

/**
 * مدل خنثی‌ی گزارش؛ ReportBuilder آن را می‌سازد و سه رندر (PDF/Excel/Word) فقط همین را می‌خوانند.
 * هیچ وابستگی به Eloquent یا کتابخانه‌ی خروجی ندارد.
 */
final class Report
{
    /**
     * @param  list<array{0: string, 1: string}>  $meta  جفت‌های «عنوان — مقدار» بالای گزارش
     * @param  list<ReportSection>  $sections
     */
    public function __construct(
        public readonly string $title,
        public readonly string $subtitle,
        public readonly array $meta,
        public readonly array $sections,
        public readonly string $generatedAt,
        public readonly string $orientation = 'portrait',
        public readonly ?string $organizationName = null,
        public readonly ?string $logoPath = null,
    ) {}

    public function hasLogo(): bool
    {
        return $this->logoPath !== null && is_file($this->logoPath);
    }
}
