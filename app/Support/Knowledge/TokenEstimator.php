<?php

declare(strict_types=1);

namespace App\Support\Knowledge;

/** تخمین ساده‌ی توکن (بدون وابستگی به مدل): حدود ۳٫۵ نویسه ≈ ۱ توکن برای متن فارسی/انگلیسی. */
final class TokenEstimator
{
    public const CHARS_PER_TOKEN = 3.5;

    public static function estimate(string $text): int
    {
        $length = mb_strlen($text);

        return $length === 0 ? 0 : max(1, (int) ceil($length / self::CHARS_PER_TOKEN));
    }

    public static function maxChars(int $tokens): int
    {
        return max(1, (int) floor($tokens * self::CHARS_PER_TOKEN));
    }
}
