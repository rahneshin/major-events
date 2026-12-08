<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Embedding;

use App\Services\Knowledge\Contracts\EmbeddingClient;

/**
 * Embedding قطعی مبتنی بر هش واژه‌ها (bag-of-words)؛ برای تست و توسعه‌ی بدون مدل.
 * متن‌هایی که واژه‌ی مشترک دارند شباهت کسینوسی بالاتری دارند.
 */
final class FakeEmbeddingClient implements EmbeddingClient
{
    public function embed(array $texts, string $kind = 'passage'): array
    {
        return array_map(fn (string $text) => $this->vector($text), array_values($texts));
    }

    public function model(): string
    {
        return 'fake-hash-v1';
    }

    public function dimensions(): int
    {
        return (int) config('retrieval.embedding.dimensions', 1024);
    }

    /** @return list<float> */
    private function vector(string $text): array
    {
        $dimensions = $this->dimensions();
        $vector = array_fill(0, $dimensions, 0.0);

        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $matches);

        foreach ($matches[0] as $word) {
            $vector[crc32($word) % $dimensions] += 1.0;
            $vector[crc32('s' . $word) % $dimensions] += 0.5;
        }

        $norm = sqrt(array_sum(array_map(fn (float $x) => $x * $x, $vector)));

        if ($norm <= 0.0) {
            $vector[0] = 1.0;

            return $vector;
        }

        return array_map(fn (float $x) => $x / $norm, $vector);
    }
}
