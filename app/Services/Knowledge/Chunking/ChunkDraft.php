<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Chunking;

final class ChunkDraft
{
    public function __construct(
        public readonly int $index,
        public readonly string $text,
        public readonly ?string $heading,
        public readonly int $pageStart,
        public readonly int $pageEnd,
        public readonly int $tokens,
    ) {}

    public function hash(): string
    {
        return hash('sha256', ($this->heading ?? '') . "\n" . $this->text);
    }
}
