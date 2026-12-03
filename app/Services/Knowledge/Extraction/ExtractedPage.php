<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

final class ExtractedPage
{
    public function __construct(
        public readonly int $number,
        public readonly string $kind,
        public readonly ?string $title,
        public readonly ?string $chapter,
        public readonly string $text,
        public readonly ?string $notes = null,
        public readonly ?string $error = null,
    ) {}
}
