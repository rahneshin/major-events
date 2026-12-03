<?php

declare(strict_types=1);

namespace App\Support\Knowledge;

final class TextCleaner
{
    /** پاک‌سازی متن استخراج‌شده: یونیکد معتبر، حذف کاراکترهای کنترلی (NUL در PostgreSQL مجاز نیست)، نرمال‌سازی فارسی */
    public static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;
        $text = str_replace(["\u{200B}", "\u{FEFF}", "\u{200E}", "\u{200F}"], '', $text);

        // ی و ک عربی ← فارسی
        $text = str_replace(["\u{064A}", "\u{0643}"], ["\u{06CC}", "\u{06A9}"], $text);

        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** تشخیص ساده‌ی زبان از روی حروف: fa | ar | en (فقط راهنما؛ در منبع ذخیره نمی‌شود) */
    public static function detectLanguage(string $text): string
    {
        $sample = mb_substr($text, 0, 20000);
        $arabicScript = preg_match_all('/\p{Arabic}/u', $sample);
        $latin = preg_match_all('/\p{Latin}/u', $sample);
        $total = $arabicScript + $latin;

        if ($total === 0) {
            return 'unknown';
        }

        if ($arabicScript / $total < 0.5) {
            return 'en';
        }

        return preg_match('/[پچژگ]/u', $sample) === 1 ? 'fa' : 'ar';
    }
}
