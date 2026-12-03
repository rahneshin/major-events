<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use App\Support\Knowledge\TextCleaner;

/**
 * خطوط متن را به «بخش/صفحه» تبدیل می‌کند و بخش‌های خیلی بلند را روی مرز خط می‌شکند.
 */
final class SectionBuilder
{
    /** @var list<ExtractedPage> */
    private array $pages = [];

    private ?string $title = null;

    private ?string $chapter = null;

    /** @var list<string> */
    private array $lines = [];

    private int $chars = 0;

    private int $counter = 0;

    public function __construct(private readonly string $kind, private readonly int $maxChars) {}

    public function start(?string $title, ?string $chapter = null): void
    {
        $this->flush();
        $this->title = $title !== null ? TextCleaner::clean($title) : null;
        $this->chapter = $chapter !== null ? TextCleaner::clean($chapter) : null;
    }

    public function chapter(): ?string
    {
        return $this->chapter;
    }

    public function add(string $line): void
    {
        $line = TextCleaner::clean($line);

        if ($line === '') {
            return;
        }

        if ($this->lines !== [] && $this->chars + mb_strlen($line) > $this->maxChars) {
            $this->flush();
        }

        $this->lines[] = $line;
        $this->chars += mb_strlen($line) + 1;
    }

    /** @return list<ExtractedPage> */
    public function finish(): array
    {
        $this->flush();

        return $this->pages;
    }

    private function flush(): void
    {
        if ($this->lines === []) {
            return;
        }

        $this->pages[] = new ExtractedPage(
            number: ++$this->counter,
            kind: $this->kind,
            title: $this->title !== '' ? $this->title : null,
            chapter: $this->chapter !== '' ? $this->chapter : null,
            text: implode("\n", $this->lines),
        );

        $this->lines = [];
        $this->chars = 0;
    }
}
