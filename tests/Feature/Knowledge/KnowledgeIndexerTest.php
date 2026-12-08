<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgePage;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\Knowledge\KnowledgeIndexer;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);
});

function ix_blocks(): array
{
    $body = trim(str_repeat('sponsorship packages and naming rights for the event. ', 14));

    return [
        ['h1', 'Chapter 1 Sponsorship'],
        ['p', $body],
        ['h1', 'Chapter 2 Ticketing'],
        ['p', trim(str_repeat('ticket pricing and box office operations. ', 16))],
    ];
}

function ix_source(?array $blocks = null): array
{
    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner), $blocks ?? ix_blocks());

    return [$owner, $source];
}

function ix_approve(KnowledgeSource $source): KnowledgeSource
{
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);

    return $source->refresh();
}

it('never indexes a source that is not approved', function () {
    [, $source] = ix_source();

    expect(app(KnowledgeIndexer::class)->index($source))->toBe(0)
        ->and(KnowledgeChunk::query()->count())->toBe(0);
});

it('builds chunks with heading and page references once the source is approved', function () {
    [, $source] = ix_source();
    ix_approve($source);

    $count = app(KnowledgeIndexer::class)->index($source->refresh());
    $chunks = KnowledgeChunk::query()->where('knowledge_source_id', $source->id)->orderBy('chunk_index')->get();

    expect($count)->toBeGreaterThanOrEqual(2)
        ->and($chunks)->toHaveCount($count)
        ->and($chunks->pluck('heading_path')->filter()->implode('|'))->toContain('Chapter 1 Sponsorship')->toContain('Chapter 2 Ticketing')
        ->and($chunks->first()->page_start)->toBeGreaterThanOrEqual(1)
        ->and($chunks->first()->content_hash)->toHaveLength(64);
});

it('skips flagged pages until a human reviews them and honours exclusions', function () {
    [, $source] = ix_source();
    ix_approve($source);

    $indexer = app(KnowledgeIndexer::class);
    $second = KnowledgePage::query()->where('knowledge_source_id', $source->id)->orderBy('number')->get()->last();

    $second->forceFill(['has_flags' => true, 'reviewed_at' => null])->save();
    $withoutFlagged = $indexer->index($source->refresh());
    expect(KnowledgeChunk::query()->pluck('heading_path')->implode('|'))->not->toContain('Ticketing');

    $second->forceFill(['reviewed_at' => now()])->save();
    expect($indexer->index($source->refresh()))->toBeGreaterThan($withoutFlagged);

    $second->forceFill(['is_excluded' => true])->save();
    $indexer->index($source->refresh());
    expect(KnowledgeChunk::query()->pluck('heading_path')->implode('|'))->not->toContain('Ticketing');
});

it('replaces old chunks on reindex instead of duplicating them', function () {
    [, $source] = ix_source();
    ix_approve($source);

    $indexer = app(KnowledgeIndexer::class);
    $first = $indexer->index($source->refresh());
    $second = $indexer->index($source->refresh());

    expect($second)->toBe($first)->and(KnowledgeChunk::query()->count())->toBe($first);
});

it('clears the index immediately when approval is withdrawn or the source is deleted', function () {
    [, $source] = ix_source();
    ix_approve($source);
    app(KnowledgeIndexer::class)->index($source->refresh());
    expect(KnowledgeChunk::query()->count())->toBeGreaterThan(0);

    $source->update(['review_status' => KnowledgeReviewStatus::from('pending')]);
    expect(KnowledgeChunk::query()->count())->toBe(0);

    ix_approve($source->refresh());
    app(KnowledgeIndexer::class)->index($source->refresh());
    expect(KnowledgeChunk::query()->count())->toBeGreaterThan(0);

    $source->delete();
    expect(KnowledgeChunk::query()->count())->toBe(0);
});

it('indexes automatically on approval when auto indexing is on', function () {
    config(['retrieval.auto_index' => true]);
    [, $source] = ix_source();

    expect(KnowledgeChunk::query()->count())->toBe(0);

    ix_approve($source);

    expect(KnowledgeChunk::query()->where('knowledge_source_id', $source->id)->count())->toBeGreaterThan(0);
});
