<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * وضعیت شواهد هر پیشنهاد (سند محصول §۱۶):
 *  documented — مستقیماً به منبع مشخص متکی است (با ارجاع معتبر)
 *  inferred — از ترکیب چند منبع و اطلاعات رویداد نتیجه‌گیری شده (با ارجاع معتبر)
 *  design_suggestion — پیشنهاد کارشناسی/خلاقانه‌ی مدل، بدون منبع مستقیم
 *  needs_review — شواهد یا اطلاعات کافی نیست
 */
enum AiEvidenceStatus: string
{
    case Documented = 'documented';
    case Inferred = 'inferred';
    case DesignSuggestion = 'design_suggestion';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return __('ai.evidence.' . $this->value);
    }

    public function requiresReferences(): bool
    {
        return in_array($this, [self::Documented, self::Inferred], true);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Documented => 'bg-pool-50 text-pool-700',
            self::Inferred => 'bg-flag-300/40 text-ink-800',
            self::DesignSuggestion => 'bg-ink-100 text-ink-700',
            self::NeedsReview => 'bg-signal-50 text-signal-700',
        };
    }
}
