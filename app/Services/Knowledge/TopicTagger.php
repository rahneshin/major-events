<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Support\Knowledge\TermMatcher;

/** پیشنهاد موضوع (۱۳ فصل) برای هر صفحه بر اساس واژه‌های کلیدی؛ فقط پیشنهاد است. */
final class TopicTagger
{
    /** @return list<string> حداکثر ۳ کلید موضوع (حداقل ۲ واژه‌ی کلیدی متمایز) */
    public function suggest(string $text): array
    {
        $scores = [];

        foreach ((array) config('knowledge.topics', []) as $topic) {
            $hits = count(TermMatcher::find($text, (array) ($topic['keywords'] ?? [])));

            if ($hits >= 2) {
                $scores[(string) $topic['key']] = $hits;
            }
        }

        arsort($scores);

        return array_slice(array_keys($scores), 0, 3);
    }
}
