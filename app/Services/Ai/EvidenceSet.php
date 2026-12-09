<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\Knowledge\Retrieval\Evidence;

/** شواهد یک ماژول + تعداد chunk حذف‌شده به‌خاطر injection + خطای بازیابی (اگر بود) */
final class EvidenceSet
{
    /** @param  list<Evidence>  $items */
    public function __construct(
        public readonly array $items,
        public readonly int $excluded = 0,
        public readonly ?string $error = null,
    ) {}

    /** @return array<int, Evidence> */
    public function byChunkId(): array
    {
        $map = [];

        foreach ($this->items as $evidence) {
            $map[$evidence->chunkId] = $evidence;
        }

        return $map;
    }

    /** @return list<array{chunk_id: int, source_id: int}> */
    public function summary(): array
    {
        return array_map(
            fn (Evidence $e): array => ['chunk_id' => $e->chunkId, 'source_id' => $e->sourceId],
            $this->items,
        );
    }
}
