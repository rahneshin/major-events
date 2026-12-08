<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Chunking;

use App\Support\Knowledge\TokenEstimator;

/**
 * Chunking ساختاری (خالص، بدون دیتابیس):
 * - مرز طبیعی: تغییر عنوان/فصل (اسلاید، بخش DOCX/MD، برگه) و شروع «ماده/بند/Article».
 * - بخش‌های کوچکِ هم‌فصل با هم ادغام می‌شوند (عنوان بخش بعدی داخل متن می‌آید).
 * - بند/پاراگراف بلند ابتدا با جمله و در نهایت با طول شکسته می‌شود؛ هیچ chunk از سقف `maxTokens` بیشتر نمی‌شود.
 * - بین chunkهای پشت‌سرهم یک همپوشانی کوچک (چند خط آخر) می‌ماند.
 * ورودی هر صفحه: number, kind, chapter, title, text, notes.
 */
final class Chunker
{
    private const ARTICLE_PATTERN = '/^\s*(?:ماده|بند|تبصره|فصل)\s*\p{N}+|^\s*(?:article|section|clause)\s+\d+/iu';

    public function __construct(
        private readonly int $targetTokens = 550,
        private readonly int $minTokens = 200,
        private readonly int $maxTokens = 800,
        private readonly int $overlapTokens = 60,
    ) {}

    public static function fromConfig(): self
    {
        $config = (array) config('retrieval.chunking', []);

        return new self(
            (int) ($config['target_tokens'] ?? 550),
            (int) ($config['min_tokens'] ?? 200),
            (int) ($config['max_tokens'] ?? 800),
            (int) ($config['overlap_tokens'] ?? 60),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @return list<ChunkDraft>
     */
    public function chunk(array $pages): array
    {
        /** @var list<ChunkDraft> $drafts */
        $drafts = [];
        $buffer = $this->emptyBuffer();

        foreach ($pages as $page) {
            $text = trim((string) ($page['text'] ?? ''));
            $notes = trim((string) ($page['notes'] ?? ''));

            if ($notes !== '') {
                $text = $text === '' ? $notes : $text . "\n" . $notes;
            }

            if ($text === '') {
                continue;
            }

            $chapter = $this->clean($page['chapter'] ?? null);
            $title = $this->clean($page['title'] ?? null);
            $heading = $this->headingPath($chapter, $title);
            $number = (int) ($page['number'] ?? 0);

            // فقط «همپوشانی» مانده و عنوان عوض شده ← همپوشانی متعلق به بخش قبل است؛ دور بریز
            if ($buffer['fresh'] === 0 && $buffer['heading'] !== $heading) {
                $buffer = $this->emptyBuffer();
            }

            if ($buffer['fresh'] > 0 && $buffer['heading'] !== $heading) {
                if ($buffer['chapter'] !== $chapter || $buffer['tokens'] >= $this->minTokens) {
                    $this->flush($buffer, $drafts, false);
                } elseif ($title !== null) {
                    // ادغام بخش‌های کوچک هم‌فصل: عنوان بخش بعدی داخل متن می‌ماند
                    $this->push($buffer, $drafts, $title, $number);
                }
            }

            if ($buffer['fresh'] === 0) {
                $buffer['heading'] = $heading;
                $buffer['chapter'] = $chapter;
            }

            foreach ($this->units($text) as $unit) {
                $this->push($buffer, $drafts, $unit, $number);
            }
        }

        $this->flush($buffer, $drafts, false);

        return $drafts;
    }

    /** @return array{units: list<array{t: string, p: int, k: int}>, tokens: int, fresh: int, heading: ?string, chapter: ?string} */
    private function emptyBuffer(): array
    {
        return ['units' => [], 'tokens' => 0, 'fresh' => 0, 'heading' => null, 'chapter' => null];
    }

    /**
     * @param  array{units: list<array{t: string, p: int, k: int}>, tokens: int, fresh: int, heading: ?string, chapter: ?string}  $buffer
     * @param  list<ChunkDraft>  $drafts
     */
    private function push(array &$buffer, array &$drafts, string $unit, int $page): void
    {
        $tokens = TokenEstimator::estimate($unit);

        if ($buffer['fresh'] > 0) {
            $isArticle = preg_match(self::ARTICLE_PATTERN, $unit) === 1;
            $overTarget = $this->targetTokens < $buffer['tokens'] + $tokens && $buffer['tokens'] >= $this->minTokens;
            $overMax = $this->maxTokens < $buffer['tokens'] + $tokens;

            if ($isArticle && $buffer['tokens'] >= $this->minTokens) {
                $this->flush($buffer, $drafts, false);
            } elseif ($overTarget || $overMax) {
                $this->flush($buffer, $drafts, true);
            }
        }

        // همپوشانی نباید باعث عبور از سقف شود
        if ($buffer['fresh'] === 0 && $buffer['units'] !== [] && $this->maxTokens < $buffer['tokens'] + $tokens) {
            $buffer['units'] = [];
            $buffer['tokens'] = 0;
        }

        $buffer['units'][] = ['t' => $unit, 'p' => $page, 'k' => $tokens];
        $buffer['tokens'] += $tokens;
        $buffer['fresh']++;
    }

    /**
     * @param  array{units: list<array{t: string, p: int, k: int}>, tokens: int, fresh: int, heading: ?string, chapter: ?string}  $buffer
     * @param  list<ChunkDraft>  $drafts
     */
    private function flush(array &$buffer, array &$drafts, bool $carryOverlap): void
    {
        if ($buffer['fresh'] === 0) {
            return;
        }

        $units = $buffer['units'];
        $text = implode("\n", array_column($units, 't'));
        $pages = array_column($units, 'p');

        $drafts[] = new ChunkDraft(
            count($drafts),
            $text,
            $buffer['heading'],
            (int) min($pages),
            (int) max($pages),
            TokenEstimator::estimate($text),
        );

        $heading = $buffer['heading'];
        $chapter = $buffer['chapter'];
        $buffer = $this->emptyBuffer();
        $buffer['heading'] = $heading;
        $buffer['chapter'] = $chapter;

        if (! $carryOverlap || $this->overlapTokens <= 0) {
            return;
        }

        $kept = [];
        $sum = 0;

        foreach (array_reverse($units) as $unit) {
            if ($sum + $unit['k'] > $this->overlapTokens) {
                break;
            }

            $sum += $unit['k'];
            array_unshift($kept, $unit);
        }

        $buffer['units'] = $kept;
        $buffer['tokens'] = $sum;
    }

    /** @return list<string> */
    private function units(string $text): array
    {
        $units = [];

        foreach (preg_split('/\n+/u', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            foreach ($this->fit($line) as $piece) {
                $units[] = $piece;
            }
        }

        return $units;
    }

    /** @return list<string> هر قطعه حداکثر `targetTokens` */
    private function fit(string $line): array
    {
        if (TokenEstimator::estimate($line) <= $this->maxTokens) {
            return [$line];
        }

        $pieces = [];
        $current = '';

        foreach (preg_split('/(?<=[.!?؟؛۔])\s+/u', $line) ?: [$line] as $sentence) {
            foreach ($this->hardSplit($sentence) as $part) {
                if ($current !== '' && TokenEstimator::estimate($current . ' ' . $part) > $this->targetTokens) {
                    $pieces[] = $current;
                    $current = $part;
                } else {
                    $current = $current === '' ? $part : $current . ' ' . $part;
                }
            }
        }

        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }

    /** @return list<string> */
    private function hardSplit(string $sentence): array
    {
        $max = TokenEstimator::maxChars($this->targetTokens);

        if (mb_strlen($sentence) <= $max) {
            return [$sentence];
        }

        return mb_str_split($sentence, $max);
    }

    private function headingPath(?string $chapter, ?string $title): ?string
    {
        $parts = [];

        foreach ([$chapter, $title] as $part) {
            if ($part !== null && ! in_array($part, $parts, true)) {
                $parts[] = $part;
            }
        }

        return $parts === [] ? null : implode(' › ', $parts);
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : mb_substr($value, 0, 400);
    }
}
