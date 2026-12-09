<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiPlanStatus;
use App\Exceptions\LimitExceededException;
use App\Models\AiPlan;
use App\Models\User;
use App\Services\EntitlementService;

/**
 * سقف ماهانه‌ی «درخواست AI» از Entitlement (`knowledge_ai_requests_per_month`).
 * یک درخواست = یک طرح (بدون توجه به تعداد ماژول). فقط طرحی مصرف حساب می‌شود که فراخوانی مدل برایش
 * شروع شده باشد (`quota_consumed_at`)؛ خطای زیرساخت پیش از فراخوانی (مثل نبودن کلید) سهمیه را نمی‌سوزاند.
 * طرح‌های در صف/در حال اجرا که هنوز مصرف نشده‌اند «رزرو» حساب می‌شوند تا با چند کلیک پشت‌سرهم از سقف عبور نشود.
 */
final class AiQuota
{
    public const LIMIT_KEY = 'knowledge_ai_requests_per_month';

    public function __construct(private readonly EntitlementService $entitlement) {}

    /** null = نامحدود */
    public function limit(User $user): ?int
    {
        return $this->entitlement->limit($user, self::LIMIT_KEY);
    }

    public function used(User $user): int
    {
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $consumed = AiPlan::query()
            ->where('created_by', $user->id)
            ->whereBetween('quota_consumed_at', [$monthStart, $monthEnd])
            ->count();

        $reserved = AiPlan::query()
            ->where('created_by', $user->id)
            ->whereNull('quota_consumed_at')
            ->whereIn('status', [AiPlanStatus::Pending->value, AiPlanStatus::Running->value])
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->count();

        return $consumed + $reserved;
    }

    /** null = نامحدود */
    public function remaining(User $user): ?int
    {
        $limit = $this->limit($user);

        return $limit === null ? null : max(0, $limit - $this->used($user));
    }

    /** @throws LimitExceededException */
    public function assertAvailable(User $user): void
    {
        $this->entitlement->assertWithinLimit($user, self::LIMIT_KEY, $this->used($user));
    }
}
