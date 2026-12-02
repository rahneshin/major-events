<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\SportMatch;
use App\Services\DoubleEliminationService;

/**
 * Step 12F — پیشروی خودکار و قفل ویرایش در جدول حذفی دوشکست (برای فرمت‌های دیگر کاری نمی‌کند).
 */
class SportMatchObserver
{
    public function __construct(private DoubleEliminationService $bracket) {}

    public function updating(SportMatch $match): void
    {
        $this->bracket->guard($match);
    }

    public function updated(SportMatch $match): void
    {
        $this->bracket->afterChange($match);
    }
}
