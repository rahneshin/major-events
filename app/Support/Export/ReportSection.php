<?php

declare(strict_types=1);

namespace App\Support\Export;

/**
 * یک جدول در گزارش. سلول‌ها یا رشته‌ی آماده‌ی نمایش‌اند، یا `['v' => عدد, 'f' => متن نمایشی]`
 * (Excel عدد واقعی می‌گیرد؛ PDF/Word متن نمایشی را).
 */
final class ReportSection
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<string|array{v: int|float, f: string}>>  $rows
     * @param  list<int>  $numericColumns  ستون‌هایی که در Excel عددی‌اند
     */
    public function __construct(
        public readonly string $title,
        public readonly array $columns = [],
        public readonly array $rows = [],
        public readonly ?string $note = null,
        public readonly array $numericColumns = [],
    ) {}

    /** سلول عددی: مقدار خام برای Excel + متن نمایشی برای PDF/Word */
    public static function num(int|float $value, string $display): array
    {
        return ['v' => $value, 'f' => $display];
    }

    public static function text(mixed $cell): string
    {
        if (is_array($cell)) {
            return (string) ($cell['f'] ?? '');
        }

        return (string) ($cell ?? '');
    }

    public static function raw(mixed $cell): int|float|string
    {
        if (is_array($cell)) {
            return $cell['v'] ?? '';
        }

        return (string) ($cell ?? '');
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }
}
