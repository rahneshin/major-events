<?php

declare(strict_types=1);

namespace App\Enums;

enum ExportStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return __('export.status.' . $this->value);
    }

    /** هنوز در صف/در حال تولید (برای poll رابط) */
    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Processing], true);
    }
}
