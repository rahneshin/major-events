<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion;

use App\Enums\AiModule;
use App\Models\AiRecommendation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * تبدیل‌گر پیشنهاد AI به یک نوع شیء اجرایی (Task، Risk، BudgetLine، …).
 *
 * افزودن نوع جدید = یک کلاس + یک خط در `config/ai.php` (`converters`) + یک تست.
 * هر پیاده‌سازی باید از سرویس‌های دامنه‌ی موجود استفاده کند (نه نوشتن مستقیم در جدول)
 * تا قواعد، سقف طرح و لاگ فعالیت همان‌جا اعمال شود.
 */
interface RecommendationConverter
{
    /** کلید یکتا در رجیستری و در `ai_recommendation_conversions.target_type` (مثلاً task، risk). */
    public function key(): string;

    public function label(): string;

    /** کلید تب هاب رویداد که شیء ساخته‌شده در آن دیده می‌شود (برای لینک «مشاهده») */
    public function tab(): string;

    /** @return list<AiModule> */
    public function modules(): array;

    public function supports(AiRecommendation $rec): bool;

    /**
     * @param  array<string, mixed>  $overrides  انتخاب‌های کاربر برای فیلدهایی که مقدار قطعی ندارند
     */
    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview;

    /**
     * داخل تراکنش اجرا می‌شود (سرویس بازبینی تراکنش را باز می‌کند). تأیید/دسترسی را صدا‌زننده بررسی کرده است.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): Model;
}
