<?php

declare(strict_types=1);

namespace App\Enums;

/** تأیید/رد/به‌تعویق در Step 18 پیاده می‌شود؛ در Step 17 همه‌ی پیشنهادها `pending` ساخته می‌شوند. */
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
}
