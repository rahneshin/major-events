<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion;

use App\Enums\RiskLevel;
use App\Enums\TaskPhase;
use App\Models\AiRecommendation;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * کمک‌های مشترک تبدیل‌گرها: خواندن «مقدار مؤثر» (ویرایش مدیر روی مقدار مدل)، نرمال‌سازی نوع‌ها
 * و ساخت ConversionField. هیچ منطق دامنه‌ای اینجا نیست.
 */
abstract class AbstractConverter implements RecommendationConverter
{
    protected function text(AiRecommendation $rec, string $field): string
    {
        return trim((string) $rec->effective($field));
    }

    protected function phase(AiRecommendation $rec): TaskPhase
    {
        $value = $rec->effective('phase');

        return $value instanceof TaskPhase
            ? $value
            : (TaskPhase::tryFrom((string) $value) ?? TaskPhase::Pre);
    }

    protected function riskLevel(AiRecommendation $rec): RiskLevel
    {
        $value = $rec->effective('risk_level');

        return $value instanceof RiskLevel
            ? $value
            : (RiskLevel::tryFrom((string) $value) ?? RiskLevel::Medium);
    }

    protected function date(AiRecommendation $rec, string $field): ?CarbonInterface
    {
        $value = $rec->effective($field);

        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }

    protected function cost(AiRecommendation $rec): ?int
    {
        $value = $rec->effective('estimated_cost');

        return $value === null || $value === '' ? null : (int) $value;
    }

    /** منبع یک فیلد: ویرایش مدیر ← `edited`؛ وگرنه مقدار داده‌شده (پیش‌فرض: مدل) */
    protected function sourceOf(AiRecommendation $rec, string $field, string $fallback = ConversionField::SOURCE_MODEL): string
    {
        return $rec->isEdited($field) ? ConversionField::SOURCE_EDITED : $fallback;
    }

    /**
     * انتخاب کاربر اگر در مقدارهای مجاز باشد؛ وگرنه پیش‌فرض.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<string|int>  $allowed
     */
    protected function chosen(array $overrides, string $name, array $allowed, string|int $default): string|int
    {
        $value = $overrides[$name] ?? null;

        if ($value !== null && $value !== '' && in_array($value, $allowed, false)) {
            return is_numeric($value) && is_int($default) ? (int) $value : $value;
        }

        return $default;
    }

    protected function field(
        string $name,
        string $label,
        mixed $value,
        ?string $display = null,
        string $source = ConversionField::SOURCE_MODEL,
        array $options = [],
    ): ConversionField {
        return new ConversionField($name, $label, $value, $display ?? $this->show($value), $source, $options);
    }

    protected function show(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($value instanceof CarbonInterface) {
            return PhoneNumber::toPersianDigits((string) Jalali::format($value));
        }

        if (is_int($value)) {
            return PhoneNumber::toPersianDigits((string) $value);
        }

        return (string) $value;
    }

    protected function money(?int $rial): string
    {
        return $rial === null ? '—' : Money::format($rial, Money::TOMAN);
    }

    protected function dateDisplay(?CarbonInterface $date): string
    {
        return $date === null ? '—' : PhoneNumber::toPersianDigits((string) Jalali::format($date));
    }

    /** برچسب فیلد پیش‌نمایش (کلید ترجمه‌ی مشترک) */
    protected function fieldLabel(string $name): string
    {
        return __('ai.review.field.' . $name);
    }
}
