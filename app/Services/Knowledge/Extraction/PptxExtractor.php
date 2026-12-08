<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Extraction;

use App\Support\Knowledge\TextCleaner;
use DOMDocument;
use DOMNode;
use DOMXPath;

final class PptxExtractor
{
    private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NS_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public function extract(string $path): ExtractedDocument
    {
        $package = new OoxmlPackage($path);

        try {
            $slidePaths = $this->orderedSlidePaths($package);

            if ($slidePaths === []) {
                throw new ExtractionException(__('knowledge.errors.unreadable_document'));
            }

            $max = (int) config('knowledge.limits.max_pages', 3000);
            $pages = [];
            $chapter = null;

            foreach ($slidePaths as $index => $slidePath) {
                if ($index >= $max) {
                    break;
                }

                $dom = $package->xml($slidePath);
                if ($dom === null) {
                    $pages[] = new ExtractedPage($index + 1, 'slide', null, $chapter, '', null, 'unreadable_slide');

                    continue;
                }

                [$title, $lines] = $this->slideContent($dom);

                if ($title !== null && preg_match('/^\s*(chapter|part|ch\.)\s*[0-9IVXivx]+|^\s*فصل\s/iu', $title) === 1) {
                    $chapter = $title;
                }

                $notes = $this->notes($package, $slidePath);

                $pages[] = new ExtractedPage(
                    number: $index + 1,
                    kind: 'slide',
                    title: $title,
                    chapter: $chapter,
                    text: TextCleaner::clean(implode("\n", $lines)),
                    notes: $notes,
                );
            }

            return new ExtractedDocument($pages, $package->coreProperties());
        } finally {
            $package->close();
        }
    }

    /** @return list<string> */
    private function orderedSlidePaths(OoxmlPackage $package): array
    {
        $presentation = $package->xml('ppt/presentation.xml');
        $rels = $package->xml('ppt/_rels/presentation.xml.rels');
        $ordered = [];

        if ($presentation !== null && $rels !== null) {
            $map = [];
            $relXp = new DOMXPath($rels);
            $relXp->registerNamespace('rel', self::NS_REL);
            foreach ($relXp->query('//rel:Relationship') as $rel) {
                $map[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
            }

            $xp = new DOMXPath($presentation);
            $xp->registerNamespace('p', self::NS_P);
            foreach ($xp->query('//p:sldIdLst/p:sldId') as $sld) {
                $rid = $sld->getAttributeNS(self::NS_R, 'id');
                if (isset($map[$rid])) {
                    $resolved = self::resolve('ppt', $map[$rid]);
                    if ($package->has($resolved)) {
                        $ordered[] = $resolved;
                    }
                }
            }
        }

        if ($ordered !== []) {
            return $ordered;
        }

        $fallback = $package->entries('#^ppt/slides/slide\d+\.xml$#');
        usort($fallback, fn (string $a, string $b) => (int) preg_replace('/\D/', '', $a) <=> (int) preg_replace('/\D/', '', $b));

        return $fallback;
    }

    /** @return array{0: ?string, 1: list<string>} */
    private function slideContent(DOMDocument $dom): array
    {
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('p', self::NS_P);
        $xp->registerNamespace('a', self::NS_A);

        $title = null;
        $lines = [];
        $skip = ['sldNum', 'dt', 'ftr', 'hdr'];

        foreach ($xp->query('//p:sp') as $shape) {
            $type = (string) $xp->evaluate('string(p:nvSpPr/p:nvPr/p:ph/@type)', $shape);

            if (in_array($type, $skip, true)) {
                continue;
            }

            $text = $this->shapeText($xp, $shape);
            if ($text === '') {
                continue;
            }

            if ($title === null && in_array($type, ['title', 'ctrTitle'], true)) {
                $title = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

                continue;
            }

            $lines[] = $text;
        }

        foreach ($xp->query('//a:tbl') as $table) {
            foreach ($xp->query('a:tr', $table) as $row) {
                $cells = [];
                foreach ($xp->query('a:tc', $row) as $cell) {
                    $value = trim(preg_replace('/\s+/u', ' ', $this->shapeText($xp, $cell)) ?? '');
                    if ($value !== '') {
                        $cells[] = $value;
                    }
                }
                if ($cells !== []) {
                    $lines[] = implode(' | ', $cells);
                }
            }
        }

        return [$title !== null ? TextCleaner::clean($title) : null, $lines];
    }

    private function shapeText(DOMXPath $xp, DOMNode $shape): string
    {
        $paragraphs = [];

        foreach ($xp->query('.//a:p', $shape) as $p) {
            $line = '';
            foreach ($xp->query('.//a:t|.//a:br', $p) as $part) {
                $line .= $part->localName === 'br' ? "\n" : $part->textContent;
            }
            if (trim($line) !== '') {
                $paragraphs[] = $line;
            }
        }

        return implode("\n", $paragraphs);
    }

    private function notes(OoxmlPackage $package, string $slidePath): ?string
    {
        $dir = dirname($slidePath);
        $relsPath = $dir . '/_rels/' . basename($slidePath) . '.rels';
        $rels = $package->xml($relsPath);

        if ($rels === null) {
            return null;
        }

        $xp = new DOMXPath($rels);
        $xp->registerNamespace('rel', self::NS_REL);

        foreach ($xp->query('//rel:Relationship') as $rel) {
            if (! str_ends_with($rel->getAttribute('Type'), '/notesSlide')) {
                continue;
            }

            $notesPath = self::resolve($dir, $rel->getAttribute('Target'));
            $dom = $package->xml($notesPath);
            if ($dom === null) {
                return null;
            }

            $nx = new DOMXPath($dom);
            $nx->registerNamespace('p', self::NS_P);
            $nx->registerNamespace('a', self::NS_A);

            $texts = [];
            foreach ($nx->query('//p:sp[p:nvSpPr/p:nvPr/p:ph[@type="body"]]') as $shape) {
                $text = $this->shapeText($nx, $shape);
                if ($text !== '') {
                    $texts[] = $text;
                }
            }

            $joined = TextCleaner::clean(implode("\n", $texts));

            return $joined !== '' ? $joined : null;
        }

        return null;
    }

    /** مسیر نسبی/مطلق ورودی بسته را به مسیر نرمال داخل zip تبدیل می‌کند */
    private static function resolve(string $baseDir, string $target): string
    {
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }

        $parts = [];
        foreach (explode('/', $baseDir . '/' . $target) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($parts);

                continue;
            }
            $parts[] = $segment;
        }

        return implode('/', $parts);
    }
}
