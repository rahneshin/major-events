<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use DOMDocument;
use ZipArchive;

/**
 * خواندن ایمن بسته‌های OOXML (docx/pptx/xlsx): محدودیت تعداد/حجم ورودی‌ها (zip-bomb) و رد XML دارای DOCTYPE (XXE).
 */
final class OoxmlPackage
{
    private ZipArchive $zip;

    public function __construct(string $path)
    {
        $this->zip = new ZipArchive;

        if ($this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ExtractionException(__('knowledge.errors.unreadable_archive'));
        }

        self::assertSafe($this->zip);
    }

    public static function assertSafe(ZipArchive $zip): void
    {
        $limits = (array) config('knowledge.limits');

        if ($zip->numFiles > (int) ($limits['max_zip_entries'] ?? 20000)) {
            throw new ExtractionException(__('knowledge.errors.archive_too_large'));
        }

        $max = (int) ($limits['max_uncompressed_mb'] ?? 300) * 1024 * 1024;
        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $total += (int) ($stat['size'] ?? 0);

            if ($total > $max) {
                throw new ExtractionException(__('knowledge.errors.archive_too_large'));
            }
        }
    }

    public function has(string $entry): bool
    {
        return $this->zip->locateName($entry) !== false;
    }

    /** @return list<string> نام ورودی‌هایی که با regex مطابقت دارند */
    public function entries(string $pattern): array
    {
        $names = [];

        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);
            if (preg_match($pattern, $name) === 1) {
                $names[] = $name;
            }
        }

        return $names;
    }

    public function xml(string $entry): ?DOMDocument
    {
        $stat = $this->zip->statName($entry);

        if ($stat === false) {
            return null;
        }

        $maxXml = (int) (config('knowledge.limits.max_xml_entry_mb', 40)) * 1024 * 1024;
        if ((int) $stat['size'] > $maxXml) {
            throw new ExtractionException(__('knowledge.errors.archive_too_large'));
        }

        $raw = $this->zip->getFromName($entry);

        if ($raw === false || $raw === '') {
            return null;
        }

        if (stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) {
            throw new ExtractionException(__('knowledge.errors.unsafe_xml'));
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($raw, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $ok ? $dom : null;
    }

    /** @return array<string, string> */
    public function coreProperties(): array
    {
        $dom = $this->xml('docProps/core.xml');

        if ($dom === null) {
            return [];
        }

        $props = [];

        foreach (['title' => 'title', 'creator' => 'author', 'created' => 'created', 'modified' => 'modified'] as $tag => $key) {
            $node = $dom->getElementsByTagName($tag)->item(0);
            $value = $node?->textContent !== null ? trim($node->textContent) : '';
            if ($value !== '') {
                $props[$key] = mb_substr($value, 0, 255);
            }
        }

        return $props;
    }

    public function close(): void
    {
        $this->zip->close();
    }
}
