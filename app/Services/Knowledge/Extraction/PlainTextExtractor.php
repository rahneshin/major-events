<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

final class PlainTextExtractor
{
    public function extract(string $path, string $extension): ExtractedDocument
    {
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new ExtractionException(__('knowledge.errors.unreadable_document'));
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        $builder = new SectionBuilder($extension === 'md' ? 'section' : 'text', (int) config('knowledge.limits.max_page_chars', 12000));

        if ($extension === 'md') {
            foreach (explode("\n", $raw) as $line) {
                if (preg_match('/^(#{1,3})\s+(.+?)\s*#*$/u', $line, $m) === 1) {
                    $builder->start($m[2], strlen($m[1]) === 1 ? $m[2] : $builder->chapter());

                    continue;
                }
                $builder->add($line);
            }
        } else {
            foreach (preg_split('/\n{2,}/', $raw) ?: [] as $paragraph) {
                $builder->add($paragraph);
            }
        }

        return new ExtractedDocument($builder->finish());
    }
}
