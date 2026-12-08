<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Enums\KnowledgePageFlag;
use App\Models\KnowledgeSource;
use App\Services\Knowledge\Extraction\ExtractedPage;
use App\Support\Knowledge\TermMatcher;

/**
 * پرچم‌گذاری خودکار صفحه‌ها (نامرتبط، قدیمی، حقوق خارجی، خطای استخراج).
 * فقط «پرچم» می‌گذارد؛ حذف از ایندکس یا نگه‌داشتن صفحه را انسان تصمیم می‌گیرد.
 */
final class QualityFlagger
{
    /** @return array<string, array<string, mixed>> */
    public function flag(ExtractedPage $page, KnowledgeSource $source): array
    {
        $flags = [];

        if ($page->error !== null) {
            $flags[KnowledgePageFlag::ExtractionError->value] = ['message' => $page->error];
        }

        $text = trim(($page->title ?? '') . "\n" . $page->text);

        if ($text === '') {
            return $flags;
        }

        $quality = (array) config('knowledge.quality');

        $offTopic = TermMatcher::find($text, (array) ($quality['off_topic_markers'] ?? []));
        if ($offTopic !== []) {
            $flags[KnowledgePageFlag::Irrelevant->value] = [
                'reason' => 'off_topic',
                'matches' => array_slice($offTopic, 0, 5),
            ];
        } elseif ($this->isLowRelevance($text, $source, $quality)) {
            $flags[KnowledgePageFlag::Irrelevant->value] = ['reason' => 'low_relevance'];
        }

        $stale = $this->staleYears($text, (int) ($quality['stale_years'] ?? 8));
        if ($stale !== []) {
            $flags[KnowledgePageFlag::Outdated->value] = ['years' => $stale];
        }

        $foreign = $this->foreignJurisdiction($text, $source, (array) ($quality['foreign_patterns'] ?? []));
        if ($foreign !== []) {
            $flags[KnowledgePageFlag::ForeignJurisdiction->value] = $foreign;
        }

        return $flags;
    }

    /** @param  array<string, mixed>  $quality */
    private function isLowRelevance(string $text, KnowledgeSource $source, array $quality): bool
    {
        if (! ($quality['flag_low_relevance'] ?? false)) {
            return false;
        }

        $tags = (array) $source->domain_tags;
        if ($tags !== [] && ! in_array('sport_events', $tags, true)) {
            return false;
        }

        $words = preg_match_all('/[\p{L}\p{N}]+/u', $text);
        if ($words < (int) ($quality['min_words_for_relevance'] ?? 40)) {
            return false;
        }

        return TermMatcher::find($text, (array) ($quality['relevance_terms'] ?? [])) === [];
    }

    /** @return list<int> سال‌های میلادیِ صفحه، فقط اگر جدیدترین سال از آستانه قدیمی‌تر باشد */
    private function staleYears(string $text, int $staleYears): array
    {
        if (preg_match_all('/(?<!\d)(19[89]\d|20[0-4]\d)(?!\d)/', $text, $m) < 1) {
            return [];
        }

        $years = array_values(array_unique(array_map('intval', $m[1])));
        sort($years);

        $cutoff = (int) now()->year - $staleYears;

        return max($years) < $cutoff ? array_slice($years, 0, 6) : [];
    }

    /**
     * @param  array<string, list<string>>  $patterns
     * @return array<string, mixed>
     */
    private function foreignJurisdiction(string $text, KnowledgeSource $source, array $patterns): array
    {
        $own = strtoupper((string) $source->jurisdiction);
        $codes = [];
        $matches = [];

        foreach ($patterns as $code => $regexes) {
            if ($own === strtoupper((string) $code)) {
                continue;
            }

            foreach ($regexes as $regex) {
                if (preg_match($regex, $text, $hit) === 1) {
                    $codes[$code] = $code;
                    $matches[] = $hit[0];
                }
            }
        }

        if ($codes === []) {
            return [];
        }

        return [
            'jurisdictions' => array_values($codes),
            'matches' => array_slice(array_values(array_unique($matches)), 0, 5),
        ];
    }
}
