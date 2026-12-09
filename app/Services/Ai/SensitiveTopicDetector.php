<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * ایمنی / پزشکی / حقوقی / مالی ⇒ needs_expert_review=true «همیشه».
 * این تشخیص قطعی و مستقل از مدل است (مدل می‌تواند فقط پرچم را بالا ببرد، هرگز پایین نمی‌آورد).
 */
final class SensitiveTopicDetector
{
    /** @return list<string> دسته‌های یافت‌شده: safety | medical | legal | financial */
    public function categories(string $text): array
    {
        $haystack = mb_strtolower($text);
        $found = [];

        foreach ((array) config('ai.sensitive_terms', []) as $category => $terms) {
            foreach ((array) $terms as $term) {
                $term = mb_strtolower((string) $term);

                if ($term !== '' && str_contains($haystack, $term)) {
                    $found[] = (string) $category;

                    break;
                }
            }
        }

        return $found;
    }
}
