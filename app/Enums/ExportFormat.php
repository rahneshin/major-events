<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * قالب فایل خروجی (Step 14). کلید «feature» با `config/plans.php` سنجیده می‌شود:
 * حساب عادی فقط `export_pdf` دارد؛ حساب سازمانی همه (`*`).
 */
enum ExportFormat: string
{
    case Pdf = 'pdf';
    case Xlsx = 'xlsx';
    case Docx = 'docx';

    public function label(): string
    {
        return __('export.format.' . $this->value);
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function mime(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Docx => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };
    }

    /** کلید ویژگی طرح (config/plans.php) */
    public function feature(): string
    {
        return match ($this) {
            self::Pdf => 'export_pdf',
            self::Xlsx => 'export_excel',
            self::Docx => 'export_word',
        };
    }
}
