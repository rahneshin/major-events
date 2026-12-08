<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use App\Services\Knowledge\Contracts\DocumentExtractor;
use App\Support\Knowledge\TextCleaner;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * استخراج از طریق سرویس Python (FastAPI) در `knowledge-extractor/`.
 * سرویس فقط JSON برمی‌گرداند و هرگز مستقیم به دیتابیس وصل نمی‌شود.
 *
 * قرارداد پاسخ POST /extract:
 * { "pages": [{"number":1,"kind":"page","title":null,"chapter":null,"text":"...","notes":null,"error":null}],
 *   "meta": {...}, "warnings": ["..."] }
 */
final class HttpDocumentExtractor implements DocumentExtractor
{
    public function extract(string $absolutePath, string $extension): ExtractedDocument
    {
        $config = (array) config('knowledge.extractor.http');
        $url = rtrim((string) ($config['url'] ?? ''), '/');

        if ($url === '') {
            throw new ExtractionException(__('knowledge.errors.extractor_unavailable'));
        }

        try {
            $response = Http::timeout((int) ($config['timeout'] ?? 300))
                ->withToken((string) ($config['token'] ?? ''))
                ->acceptJson()
                ->attach('file', (string) file_get_contents($absolutePath), 'document.' . $extension)
                ->post($url . '/extract', ['extension' => $extension]);
        } catch (Throwable) {
            throw new ExtractionException(__('knowledge.errors.extractor_unavailable'));
        }

        if (! $response->successful()) {
            throw new ExtractionException(__('knowledge.errors.extractor_failed'));
        }

        $data = $response->json();
        if (! is_array($data) || ! is_array($data['pages'] ?? null)) {
            throw new ExtractionException(__('knowledge.errors.extractor_failed'));
        }

        $max = (int) config('knowledge.limits.max_pages', 3000);
        $pages = [];

        foreach (array_slice($data['pages'], 0, $max) as $i => $row) {
            if (! is_array($row)) {
                continue;
            }

            $pages[] = new ExtractedPage(
                number: (int) ($row['number'] ?? $i + 1),
                kind: in_array($row['kind'] ?? '', ['page', 'slide', 'section', 'sheet', 'text'], true) ? $row['kind'] : 'page',
                title: isset($row['title']) ? mb_substr(TextCleaner::clean((string) $row['title']), 0, 500) : null,
                chapter: isset($row['chapter']) ? mb_substr(TextCleaner::clean((string) $row['chapter']), 0, 500) : null,
                text: TextCleaner::clean((string) ($row['text'] ?? '')),
                notes: isset($row['notes']) ? TextCleaner::clean((string) $row['notes']) : null,
                error: isset($row['error']) ? mb_substr((string) $row['error'], 0, 100) : null,
            );
        }

        return new ExtractedDocument(
            $pages,
            is_array($data['meta'] ?? null) ? $data['meta'] : [],
            array_values(array_map('strval', array_slice((array) ($data['warnings'] ?? []), 0, 20))),
        );
    }
}
