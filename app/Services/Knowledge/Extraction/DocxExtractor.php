<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use DOMElement;
use DOMNode;
use DOMXPath;

final class DocxExtractor
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function extract(string $path): ExtractedDocument
    {
        $package = new OoxmlPackage($path);

        try {
            $dom = $package->xml('word/document.xml');

            if ($dom === null) {
                throw new ExtractionException(__('knowledge.errors.unreadable_document'));
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', self::NS_W);

            $body = $xpath->query('/w:document/w:body')->item(0);

            if ($body === null) {
                throw new ExtractionException(__('knowledge.errors.unreadable_document'));
            }

            $builder = new SectionBuilder('section', (int) config('knowledge.limits.max_page_chars', 12000));
            $this->walk($body, $xpath, $builder);

            return new ExtractedDocument($builder->finish(), $package->coreProperties());
        } finally {
            $package->close();
        }
    }

    private function walk(DOMNode $container, DOMXPath $xpath, SectionBuilder $builder): void
    {
        foreach ($container->childNodes as $node) {
            if (! $node instanceof DOMElement || $node->namespaceURI !== self::NS_W) {
                continue;
            }

            switch ($node->localName) {
                case 'p':
                    $this->paragraph($node, $xpath, $builder);

                    break;

                case 'tbl':
                    $this->table($node, $xpath, $builder);

                    break;

                case 'sdt':
                    $content = $xpath->query('w:sdtContent', $node)->item(0);
                    if ($content !== null) {
                        $this->walk($content, $xpath, $builder);
                    }

                    break;
            }
        }
    }

    private function paragraph(DOMElement $p, DOMXPath $xpath, SectionBuilder $builder): void
    {
        $text = $this->text($p, $xpath);

        if (trim($text) === '') {
            return;
        }

        $level = $this->headingLevel($p, $xpath);

        if ($level === 1) {
            $builder->start($text, $text);

            return;
        }

        if ($level === 2) {
            $builder->start($text, $builder->chapter());

            return;
        }

        $builder->add($text);
    }

    private function table(DOMElement $table, DOMXPath $xpath, SectionBuilder $builder): void
    {
        foreach ($xpath->query('w:tr', $table) as $row) {
            $cells = [];

            foreach ($xpath->query('w:tc', $row) as $cell) {
                $value = trim(preg_replace('/\s+/u', ' ', $this->text($cell, $xpath)) ?? '');
                if ($value !== '') {
                    $cells[] = $value;
                }
            }

            if ($cells !== []) {
                $builder->add(implode(' | ', $cells));
            }
        }
    }

    private function text(DOMNode $node, DOMXPath $xpath): string
    {
        $out = '';

        foreach ($xpath->query('.//w:t|.//w:tab|.//w:br|.//w:cr', $node) as $part) {
            $out .= match ($part->localName) {
                'tab' => "\t",
                'br', 'cr' => "\n",
                default => $part->textContent,
            };
        }

        return $out;
    }

    private function headingLevel(DOMElement $p, DOMXPath $xpath): int
    {
        $outline = $xpath->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $p);

        if ($outline !== '' && is_numeric($outline)) {
            return ((int) $outline) + 1;
        }

        $style = (string) $xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $p);

        if (preg_match('/^(heading|عنوان)\s?(\d)$/iu', $style, $m) === 1) {
            return (int) $m[2];
        }

        if (strcasecmp($style, 'Title') === 0) {
            return 1;
        }

        return 0;
    }
}
