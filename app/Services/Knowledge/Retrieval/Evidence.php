<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Retrieval;

/** یک شاهد بازیابی‌شده؛ متن «داده» است و هرگز دستور تلقی نمی‌شود. */
final class Evidence
{
    /** @param  list<string>  $topics */
    public function __construct(
        public readonly int $chunkId,
        public readonly int $sourceId,
        public readonly string $sourceUuid,
        public readonly string $sourceTitle,
        public readonly ?string $author,
        public readonly ?int $year,
        public readonly ?string $edition,
        public readonly ?string $authority,
        public readonly ?string $heading,
        public readonly int $pageStart,
        public readonly int $pageEnd,
        public readonly string $text,
        public readonly array $topics,
        public readonly float $score,
        public readonly ?int $vectorRank,
        public readonly ?int $textRank,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'chunk_id' => $this->chunkId,
            'source_id' => $this->sourceId,
            'source_uuid' => $this->sourceUuid,
            'source_title' => $this->sourceTitle,
            'author' => $this->author,
            'year' => $this->year,
            'edition' => $this->edition,
            'authority' => $this->authority,
            'heading' => $this->heading,
            'page_start' => $this->pageStart,
            'page_end' => $this->pageEnd,
            'text' => $this->text,
            'topics' => $this->topics,
            'score' => round($this->score, 6),
            'vector_rank' => $this->vectorRank,
            'text_rank' => $this->textRank,
        ];
    }
}
