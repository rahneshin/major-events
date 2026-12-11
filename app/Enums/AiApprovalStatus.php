<?php

declare(strict_types=1);

namespace App\Enums;

/** تأیید/رد/به‌تعویق در Step 18A (`RecommendationReviewService`)؛ پیشنهادها `pending` ساخته می‌شوند. */
enum AiApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Deferred = 'deferred';

    public function label(): string
    {
        return __('ai.approval.' . $this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-ink-100 text-ink-700',
            self::Approved => 'bg-green-50 text-green-800',
            self::Rejected => 'bg-signal-50 text-signal-700',
            self::Deferred => 'bg-flag-100 text-ink-800',
        };
    }
}
