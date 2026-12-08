<?php

declare(strict_types=1);

namespace App\Enums;

enum ExportReportType: string
{
    case Program = 'program';
    case Tasks = 'tasks';
    case Budget = 'budget';
    case Risks = 'risks';

    public function label(): string
    {
        return __('export.report.' . $this->value);
    }

    public function hint(): string
    {
        return __('export.report_hint.' . $this->value);
    }

    /** جهت صفحه‌ی PDF/Word: جدول‌های پهن افقی چاپ می‌شوند */
    public function orientation(): string
    {
        return match ($this) {
            self::Program => 'portrait',
            self::Tasks, self::Budget, self::Risks => 'landscape',
        };
    }
}
