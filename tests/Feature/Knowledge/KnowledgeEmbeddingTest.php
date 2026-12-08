<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Models\KnowledgeChunk;
use App\Models\User;
use App\Services\Knowledge\Contracts\EmbeddingClient;
use App\Services\Knowledge\Embedding\ChunkEmbedder;
use App\Services\Knowledge\Embedding\EmbeddingException;
use App\Services\Knowledge\Embedding\FakeEmbeddingClient;
use App\Services\Knowledge\Embedding\HttpEmbeddingClient;
use App\Services\Knowledge\KnowledgeIndexer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function em_cosine(array $a, array $b): float
{
    return array_sum(array_map(fn ($x, $y) => $x * $y, $a, $b));
}

it('binds the fake client in tests and the http client otherwise', function () {
    expect(app(EmbeddingClient::class))->toBeInstanceOf(FakeEmbeddingClient::class);

    config(['retrieval.embedding.driver' => 'http']);

    expect(app(EmbeddingClient::class))->toBeInstanceOf(HttpEmbeddingClient::class);
});

it('produces normalized deterministic fake vectors where shared words mean higher similarity', function () {
    config(['retrieval.embedding.dimensions' => 128]);
    $client = new FakeEmbeddingClient;

    [$a, $b, $c] = $client->embed(['sponsorship packages for the event', 'event sponsorship packages', 'weather forecast tomorrow']);

    expect($a)->toHaveCount(128)
        ->and(round(em_cosine($a, $a), 5))->toBe(1.0)
        ->and(em_cosine($a, $b))->toBeGreaterThan(em_cosine($a, $c))
        ->and($client->embed(['same text']))->toBe($client->embed(['same text']));
});

it('sends batches to the embedder service with the bearer token and validates the response', function () {
    config([
        'retrieval.embedding.driver' => 'http',
        'retrieval.embedding.dimensions' => 3,
        'retrieval.embedding.batch_size' => 2,
        'retrieval.embedding.http.url' => 'http://embedder.test',
        'retrieval.embedding.http.token' => 'secret',
    ]);

    Http::fake(function ($request) {
        $count = count($request['texts']);

        return Http::response(['model' => 'm', 'dimensions' => 3, 'embeddings' => array_fill(0, $count, [0.1, 0.2, 0.3])]);
    });

    $vectors = (new HttpEmbeddingClient)->embed(['a', 'b', 'c'], 'query');

    expect($vectors)->toHaveCount(3)->and($vectors[0])->toBe([0.1, 0.2, 0.3]);

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret')
        && $request->url() === 'http://embedder.test/embed'
        && $request['kind'] === 'query');
});

it('fails loudly on dimension mismatch, bad responses and outages', function () {
    config(['retrieval.embedding.dimensions' => 4, 'retrieval.embedding.http.url' => 'http://embedder.test']);

    Http::fake(['*' => Http::sequence()
        ->push(['embeddings' => [[0.1, 0.2]]])
        ->push(['embeddings' => []])
        ->push('boom', 500)]);

    expect(fn () => (new HttpEmbeddingClient)->embed(['a']))->toThrow(EmbeddingException::class, 'embedder_dimension_mismatch')
        ->and(fn () => (new HttpEmbeddingClient)->embed(['a']))->toThrow(EmbeddingException::class, 'embedder_bad_response')
        ->and(fn () => (new HttpEmbeddingClient)->embed(['a']))->toThrow(EmbeddingException::class, 'embedder_failed:500');
});

it('embeds pending chunks into the vector column and skips the ones already done', function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);

    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner), [
        ['h1', 'Chapter 1 Sponsorship'],
        ['p', trim(str_repeat('sponsorship packages and naming rights for the event. ', 14))],
    ]);
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);
    app(KnowledgeIndexer::class)->index($source->refresh());

    $pending = KnowledgeChunk::query()->whereNull('embedded_at')->count();
    expect($pending)->toBeGreaterThan(0);

    $embedder = app(ChunkEmbedder::class);

    expect($embedder->embedPending($source->id))->toBe($pending)
        ->and($embedder->embedPending($source->id))->toBe(0)
        ->and(KnowledgeChunk::query()->whereNull('embedded_at')->count())->toBe(0)
        ->and(KnowledgeChunk::query()->first()->embedding_model)->toBe('fake-hash-v1');

    $dims = DB::selectOne('select vector_dims(embedding) as d from knowledge_chunks limit 1');
    expect((int) $dims->d)->toBe((int) config('retrieval.embedding.dimensions'));
});

it('re-embeds chunks when the embedding model changes', function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);

    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner));
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);
    app(KnowledgeIndexer::class)->index($source->refresh());
    app(ChunkEmbedder::class)->embedPending();

    DB::table('knowledge_chunks')->update(['embedding_model' => 'old-model']);

    expect(app(ChunkEmbedder::class)->embedPending())->toBeGreaterThan(0)
        ->and(KnowledgeChunk::query()->where('embedding_model', 'fake-hash-v1')->count())->toBeGreaterThan(0);
});

it('embeds automatically after approval when auto indexing is on', function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true, 'retrieval.auto_index' => true]);

    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner));
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);

    expect(KnowledgeChunk::query()->where('knowledge_source_id', $source->id)->whereNotNull('embedded_at')->count())->toBeGreaterThan(0);
});
