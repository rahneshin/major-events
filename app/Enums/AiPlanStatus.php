<?php

declare(strict_types=1);

namespace App\Enums;

enum AiPlanStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Running], true);
    }

    public function label(): string
    {
        return __('ai.status.' . $this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-ink-100 text-ink-700',
            self::Running => 'bg-flag-300/40 text-ink-800',
            self::Completed => 'bg-pool-50 text-pool-700',
            self::Failed => 'bg-signal-50 text-signal-700',
        };
    }
}
