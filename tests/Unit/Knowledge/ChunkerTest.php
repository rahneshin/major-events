<?php

use App\Services\Knowledge\Chunking\Chunker;

function ck_page(int $number, string $text, array $extra = []): array
{
    return $extra + [
        'number' => $number,
        'kind' => 'page',
        'chapter' => null,
        'title' => null,
        'text' => $text,
        'notes' => null,
    ];
}

it('packs short pages into bounded chunks and keeps the page range', function () {
    $pages = [];
    foreach (range(1, 30) as $n) {
        $pages[] = ck_page($n, trim(str_repeat('word ', 80)));
    }

    $chunks = (new Chunker)->chunk($pages);

    expect($chunks)->not->toBeEmpty()
        ->and($chunks[0]->pageStart)->toBe(1)
        ->and(end($chunks)->pageEnd)->toBe(30);

    foreach ($chunks as $i => $chunk) {
        expect($chunk->index)->toBe($i)->and($chunk->tokens)->toBeLessThanOrEqual(800);

        if ($i > 0) {
            expect($chunk->pageStart)->toBeLessThanOrEqual($chunks[$i - 1]->pageEnd + 1);
        }
    }
});

it('starts a new chunk when the heading changes and keeps the heading path', function () {
    $body = trim(str_repeat('lorem ', 200));

    $chunks = (new Chunker)->chunk([
        ck_page(1, $body, ['kind' => 'section', 'chapter' => 'Chapter 1', 'title' => 'Part A']),
        ck_page(2, $body, ['kind' => 'section', 'chapter' => 'Chapter 1', 'title' => 'Part B']),
    ]);

    expect($chunks)->toHaveCount(2)
        ->and($chunks[0]->heading)->toBe('Chapter 1 › Part A')
        ->and($chunks[1]->heading)->toBe('Chapter 1 › Part B');
});

it('merges tiny sections of the same chapter and keeps their titles inline', function () {
    $pages = [];
    foreach (['A', 'B', 'C'] as $i => $letter) {
        $pages[] = ck_page($i + 1, 'short body ' . $letter, ['kind' => 'section', 'chapter' => 'Chapter 1', 'title' => 'Part ' . $letter]);
    }

    $chunks = (new Chunker)->chunk($pages);

    expect($chunks)->toHaveCount(1)
        ->and($chunks[0]->heading)->toBe('Chapter 1 › Part A')
        ->and($chunks[0]->text)->toContain('Part B')->toContain('Part C')->toContain('short body C')
        ->and($chunks[0]->pageStart)->toBe(1)
        ->and($chunks[0]->pageEnd)->toBe(3);
});

it('never merges sections of different chapters', function () {
    $chunks = (new Chunker)->chunk([
        ck_page(1, 'tiny a', ['kind' => 'section', 'chapter' => 'Chapter 1', 'title' => 'Part A']),
        ck_page(2, 'tiny b', ['kind' => 'section', 'chapter' => 'Chapter 2', 'title' => 'Part B']),
    ]);

    expect($chunks)->toHaveCount(2);
});

it('splits an oversized paragraph on sentence boundaries without losing text', function () {
    $sentences = [];
    foreach (range(0, 399) as $i) {
        $sentences[] = "This is sentence number {$i}.";
    }

    $chunks = (new Chunker)->chunk([ck_page(1, implode(' ', $sentences))]);
    $joined = implode(' ', array_map(fn ($c) => $c->text, $chunks));

    expect(count($chunks))->toBeGreaterThanOrEqual(2)
        ->and($joined)->toContain('number 0.')->toContain('number 399.');

    foreach ($chunks as $chunk) {
        expect($chunk->tokens)->toBeLessThanOrEqual(800);
    }
});

it('starts a new chunk at an article boundary once the current one is big enough', function () {
    $text = 'Article 1 ' . trim(str_repeat('text ', 200)) . "\nArticle 2 " . trim(str_repeat('text ', 200));

    $chunks = (new Chunker)->chunk([ck_page(1, $text)]);

    expect($chunks)->toHaveCount(2)
        ->and($chunks[1]->text)->toStartWith('Article 2');

    $persian = 'ماده ۱ ' . trim(str_repeat('متن ', 200)) . "\nماده ۲ " . trim(str_repeat('متن ', 200));

    expect((new Chunker)->chunk([ck_page(1, $persian)]))->toHaveCount(2);
});

it('includes slide notes and skips pages without any text', function () {
    $chunks = (new Chunker)->chunk([
        ck_page(1, '', ['kind' => 'slide', 'title' => 'Intro', 'notes' => 'speaker note here']),
        ck_page(2, '', ['kind' => 'slide', 'title' => 'Empty']),
    ]);

    expect($chunks)->toHaveCount(1)->and($chunks[0]->text)->toContain('speaker note here');
});

it('repeats the last lines of a chunk at the start of the next one', function () {
    $lines = [];
    foreach (range(1, 40) as $i) {
        $lines[] = sprintf('Line %02d ', $i) . str_repeat('x', 90);
    }

    $chunks = (new Chunker)->chunk([ck_page(1, implode("\n", $lines))]);

    expect(count($chunks))->toBeGreaterThanOrEqual(2);

    $previousLines = explode("\n", $chunks[0]->text);
    $lastLine = end($previousLines);

    expect($chunks[1]->text)->toContain($lastLine);
});

it('drops the overlap when the next page belongs to another heading', function () {
    $lines = [];
    foreach (range(1, 40) as $i) {
        $lines[] = sprintf('Line %02d ', $i) . str_repeat('x', 90);
    }

    $chunks = (new Chunker)->chunk([
        ck_page(1, implode("\n", $lines), ['kind' => 'section', 'chapter' => 'C1', 'title' => 'A']),
        ck_page(2, 'second part content', ['kind' => 'section', 'chapter' => 'C2', 'title' => 'B']),
    ]);

    $last = end($chunks);

    expect($last->heading)->toBe('C2 › B')->and($last->text)->not->toContain('Line');
});
