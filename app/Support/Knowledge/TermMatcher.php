<?php

declare(strict_types=1);

namespace App\Support\Knowledge;

/**
 * تطبیق واژه با مرز یونیکد. واژه‌ی منتهی به «*» یعنی تطبیق پیشوندی (مثلاً sponsor* ← sponsorship).
 */
final class TermMatcher
{
    /** @var array<string, string> */
    private static array $compiled = [];

    /**
     * @param  list<string>  $terms
     * @return list<string> واژه‌های یافت‌شده (یکتا)
     */
    public static function find(string $text, array $terms): array
    {
        $found = [];

        foreach ($terms as $term) {
            if ($term === '') {
                continue;
            }

            if (preg_match(self::regex($term), $text) === 1) {
                $found[] = $term;
            }
        }

        return $found;
    }

    private static function regex(string $term): string
    {
        if (isset(self::$compiled[$term])) {
            return self::$compiled[$term];
        }

        $prefix = str_ends_with($term, '*');
        $core = $prefix ? substr($term, 0, -1) : $term;

        return self::$compiled[$term] = '/(?<![\p{L}\p{N}])'
            . preg_quote($core, '/')
            . ($prefix ? '' : '(?![\p{L}\p{N}])')
            . '/iu';
    }
}
