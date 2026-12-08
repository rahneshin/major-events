<?php

declare(strict_types=1);

namespace App\Enums;

enum KnowledgeProcessingStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Processed = 'processed';
    case Failed = 'failed';

    public function label(): string
    {
        return __('knowledge.processing.' . $this->value);
    }

    /** هنوز در صف/در حال پردازش (برای poll رابط) */
    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Processing], true);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Pending, self::Processing => 'gray',
            self::Processed => 'success',
            self::Failed => 'danger',
        };
    }
}
