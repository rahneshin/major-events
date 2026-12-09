<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiModule;
use App\Models\Event;

/**
 * تشخیص خلأ: اطلاعات ناقص ← سؤال تکمیلی «قبل از تولید».
 *  - blocking: بدون ورزش یا بدون هدف، برنامه‌ی معنادار ممکن نیست.
 *  - soft: با تأیید مدیر («ادامه با فرض‌ها») می‌شود ادامه داد؛ فرض‌ها در خروجی ثبت می‌شوند.
 * پاسخ غیرخالی کاربر خلأ را برطرف می‌کند و به‌عنوان «داده‌ی تکمیلی» به پرامپت می‌رود.
 */
final class GapDetector
{
    public const KEYS = ['sport_type', 'goals', 'start_date', 'location', 'expected_participants', 'budget_estimate', 'expected_spectators'];

    /**
     * @param  list<AiModule>  $modules
     * @param  array<string, string>  $answers
     * @return list<Gap> فقط خلأهای حل‌نشده
     */
    public function detect(Event $event, array $modules, array $answers = []): array
    {
        $event->loadMissing('goals');

        $values = array_map(fn (AiModule $m): string => $m->value, $modules);
        $wants = fn (string ...$names): bool => array_intersect($names, $values) !== [];
        $gaps = [];

        if (blank($event->sport_type)) {
            $gaps[] = new Gap('sport_type', true);
        }

        if ($event->goals->isEmpty() && $event->main_goal_type === null) {
            $gaps[] = new Gap('goals', true);
        }

        if ($event->start_date === null) {
            $gaps[] = new Gap('start_date', false);
        }

        if (blank($event->venue_name) && blank($event->city)) {
            $gaps[] = new Gap('location', false);
        }

        if (empty($event->expected_participants)) {
            $gaps[] = new Gap('expected_participants', false);
        }

        if ($event->budget_estimate === null && $wants('budget', 'sponsorship', 'marketing')) {
            $gaps[] = new Gap('budget_estimate', false);
        }

        if (empty($event->expected_spectators) && $wants('marketing', 'sponsorship')) {
            $gaps[] = new Gap('expected_spectators', false);
        }

        return array_values(array_filter(
            $gaps,
            fn (Gap $gap): bool => trim((string) ($answers[$gap->key] ?? '')) === '',
        ));
    }

    /**
     * فقط پاسخ‌های مربوط به کلیدهای شناخته‌شده، کوتاه‌شده و خنثی‌سازی‌شده.
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, string>
     */
    public function cleanAnswers(array $answers): array
    {
        $max = (int) config('ai.plan.max_answer_chars', 500);
        $clean = [];

        foreach (self::KEYS as $key) {
            $value = trim((string) ($answers[$key] ?? ''));

            if ($value !== '') {
                $clean[$key] = InjectionGuard::neutralize(mb_substr($value, 0, $max));
            }
        }

        return $clean;
    }
}
