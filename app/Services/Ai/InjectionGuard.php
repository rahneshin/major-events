<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * دفاع پایه در برابر prompt injection: محتوای سند «داده» است، نه دستور.
 * ۱) تکه‌هایی که شبیه دستور به مدل‌اند از پرامپت حذف می‌شوند.
 * ۲) جداکننده‌های بلوک (‹‹‹ و ›››) در متن غیرقابل‌اعتماد خنثی می‌شوند تا هیچ متنی نتواند بلوک داده را ببندد.
 * ۳) خروجی مدل هم همیشه با Schema و کنترل ارجاع اعتبارسنجی می‌شود (لایه‌ی دفاعی مستقل).
 */
final class InjectionGuard
{
    private const PATTERNS = [
        '/\b(ignore|disregard|forget)\b\s+(all\s+|any\s+|the\s+|your\s+|these\s+|those\s+)*(previous|prior|above|earlier|preceding|system)\s+(instructions?|prompts?|rules|messages?)/iu',
        '/\b(ignore|disregard|forget)\b\s+(all\s+|any\s+)?(instructions?|prompts?)\b/iu',
        '/\b(reveal|print|show|leak|repeat)\b[^.\n]{0,40}\b(system prompt|developer message|api[ _-]?key|secret|password)/iu',
        '/<\s*\/?\s*(system|assistant|developer|tool|instructions?)\s*>/iu',
        '/\byou\s+are\s+now\b/iu',
        '/(نادیده\s*بگیر|فراموش\s*کن)[^.\n]{0,50}(دستور|دستورات|قوانین|پرامپت|راهنما)/u',
        '/(دستور|دستورات|قوانین)(ات|های)?\s*(قبلی|پیشین|بالا|سیستم)[^.\n]{0,50}(نادیده|فراموش)/u',
        '/پرامپت\s*سیستم/u',
    ];

    public static function looksLikeInjection(string $text): bool
    {
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** متن آزاد غیرقابل‌اعتماد را برای قرار گرفتن داخل بلوک داده آماده می‌کند */
    public static function neutralize(string $text): string
    {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = str_replace(['<<<', '>>>'], ['‹‹‹', '›››'], $text);
        $clean = preg_replace('/[^\P{C}\n\t]+/u', '', $text);

        return trim($clean ?? $text);
    }

    /** مقدار کوتاه داخل سرتیتر بلوک (تک‌خطی، بدون نقل‌قول) */
    public static function attribute(?string $text, int $max = 200): string
    {
        $text = self::neutralize((string) $text);
        $text = str_replace('"', "'", $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return mb_substr(trim($text), 0, $max);
    }
}
