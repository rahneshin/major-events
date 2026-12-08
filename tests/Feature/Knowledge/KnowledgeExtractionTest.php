<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Services\Knowledge\Extraction\ExtractionException;
use App\Services\Knowledge\Extraction\LocalDocumentExtractor;
use App\Services\Knowledge\Extraction\OoxmlPackage;
use App\Support\Knowledge\TermMatcher;
use App\Support\Knowledge\TextCleaner;
use Smalot\PdfParser\Parser;

it('extracts docx sections with chapter structure and tables', function () {
    $path = kn_docx_path([
        ['h1', 'Chapter 1 Basics'],
        ['p', 'Sponsorship text for the event.'],
        ['h2', 'Planning'],
        ['p', 'Plan the schedule.'],
        ['tbl', [['Item', 'Cost'], ['Hall', '5000']]],
    ]);

    $doc = app(LocalDocumentExtractor::class)->extract($path, 'docx');

    expect($doc->pages)->toHaveCount(2)
        ->and($doc->pages[0]->title)->toBe('Chapter 1 Basics')
        ->and($doc->pages[0]->chapter)->toBe('Chapter 1 Basics')
        ->and($doc->pages[0]->text)->toContain('Sponsorship text')
        ->and($doc->pages[1]->title)->toBe('Planning')
        ->and($doc->pages[1]->chapter)->toBe('Chapter 1 Basics')
        ->and($doc->pages[1]->text)->toContain('Item | Cost')
        ->and($doc->pages[1]->text)->toContain('Hall | 5000');
});

it('extracts pptx slides in order with titles, chapters and notes', function () {
    $path = kn_pptx_path([
        ['title' => 'Chapter 1: Event Industry', 'body' => ['Sport tourism overview']],
        ['title' => 'Budget', 'body' => ['Line one', 'Line two'], 'notes' => 'Speaker note here'],
    ]);

    $doc = app(LocalDocumentExtractor::class)->extract($path, 'pptx');

    expect($doc->pages)->toHaveCount(2)
        ->and($doc->pages[0]->kind)->toBe('slide')
        ->and($doc->pages[0]->number)->toBe(1)
        ->and($doc->pages[0]->title)->toBe('Chapter 1: Event Industry')
        ->and($doc->pages[1]->title)->toBe('Budget')
        ->and($doc->pages[1]->chapter)->toBe('Chapter 1: Event Industry')
        ->and($doc->pages[1]->text)->toContain('Line one')->toContain('Line two')
        ->and($doc->pages[1]->notes)->toBe('Speaker note here');
});

it('extracts one page per xlsx sheet', function () {
    $path = kn_xlsx_path([
        'Budget' => [['Item', 'Cost'], ['Hall', 5000]],
        'Risks' => [['Risk'], ['Crowd']],
    ]);

    $doc = app(LocalDocumentExtractor::class)->extract($path, 'xlsx');

    expect($doc->pages)->toHaveCount(2)
        ->and($doc->pages[0]->kind)->toBe('sheet')
        ->and($doc->pages[0]->title)->toBe('Budget')
        ->and($doc->pages[0]->text)->toContain('Item | Cost')->toContain('Hall | 5000')
        ->and($doc->pages[1]->title)->toBe('Risks');
});

it('splits markdown by headings and plain text by paragraphs', function () {
    $md = kn_text_path("# Title\nintro line\n## Part\nbody line\n", 'md');
    $doc = app(LocalDocumentExtractor::class)->extract($md, 'md');

    expect($doc->pages)->toHaveCount(2)
        ->and($doc->pages[0]->title)->toBe('Title')
        ->and($doc->pages[1]->title)->toBe('Part')
        ->and($doc->pages[1]->chapter)->toBe('Title');

    $txt = kn_text_path("first paragraph\n\nsecond paragraph", 'txt');
    $doc = app(LocalDocumentExtractor::class)->extract($txt, 'txt');

    expect($doc->pages)->toHaveCount(1)
        ->and($doc->pages[0]->text)->toContain('first paragraph')->toContain('second paragraph');
});

it('splits very long sections into several pages', function () {
    config(['knowledge.limits.max_page_chars' => 100]);

    $blocks = [['h1', 'Long']];
    for ($i = 0; $i < 10; $i++) {
        $blocks[] = ['p', str_repeat('word ', 12) . $i];
    }

    $doc = app(LocalDocumentExtractor::class)->extract(kn_docx_path($blocks), 'docx');

    expect(count($doc->pages))->toBeGreaterThan(3)
        ->and($doc->pages[1]->title)->toBe('Long');
});

it('rejects xml with a doctype declaration (XXE protection)', function () {
    $xml = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&x;</w:t></w:r></w:p></w:body></w:document>';

    $path = kn_zip(['word/document.xml' => $xml]);

    app(LocalDocumentExtractor::class)->extract($path, 'docx');
})->throws(ExtractionException::class);

it('rejects archives with too many entries', function () {
    config(['knowledge.limits.max_zip_entries' => 2]);

    $path = kn_zip(['a.txt' => 'a', 'b.txt' => 'b', 'c.txt' => 'c']);

    new OoxmlPackage($path);
})->throws(ExtractionException::class);

it('fails gracefully when the pdf parser is not installed', function () {
    $path = kn_text_path("%PDF-1.4\n", 'pdf');

    app(LocalDocumentExtractor::class)->extract($path, 'pdf');
})->throws(ExtractionException::class)->skip(
    class_exists(Parser::class),
    'smalot/pdfparser is installed',
);

it('matches terms on unicode word boundaries with prefix support', function () {
    expect(TermMatcher::find('The ECG strip', ['ecg']))->toBe(['ecg'])
        ->and(TermMatcher::find('decgx', ['ecg']))->toBe([])
        ->and(TermMatcher::find('Sponsorship packages', ['sponsor*']))->toBe(['sponsor*'])
        ->and(TermMatcher::find('بودجه‌ریزی رویداد', ['رویداد*']))->toBe(['رویداد*']);
});

it('cleans extracted text for storage', function () {
    $dirty = "a\x00b\r\nيك \u{200B}text\n\n\n\nend";

    expect(TextCleaner::clean($dirty))->toBe("ab\nیک text\n\nend")
        ->and(TextCleaner::detectLanguage('این یک متن فارسی است که چاپ می‌شود'))->toBe('fa')
        ->and(TextCleaner::detectLanguage('This is English text'))->toBe('en');
});
