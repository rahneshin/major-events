<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Models\KnowledgeSource;
use App\Models\RetrievalLog;
use App\Models\User;
use App\Services\Knowledge\Contracts\EmbeddingClient;
use App\Services\Knowledge\Embedding\ChunkEmbedder;
use App\Services\Knowledge\Embedding\EmbeddingException;
use App\Services\Knowledge\KnowledgeIndexer;
use App\Services\Knowledge\Retrieval\RetrievalRequest;
use App\Services\Knowledge\Retrieval\RetrievalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);
});

function rt_blocks(): array
{
    return [
        ['h1', 'Chapter 5 Sponsorship'],
        ['p', trim(str_repeat('sponsorship packages naming rights activation and in-kind partners for the event. ', 11))],
        ['h1', 'Chapter 7 Ticketing'],
        ['p', trim(str_repeat('ticket pricing box office sales and spectator seating for the event. ', 12))],
        ['h1', 'Chapter 10 Risk'],
        ['p', trim(str_repeat('risk register insurance waivers and safety plans for the event. ', 13))],
    ];
}

/** منبع تأییدشده، ایندکس‌شده و embed‌شده */
function rt_ready(User $actor, $organization = null, ?array $blocks = null, array $meta = []): KnowledgeSource
{
    $source = kn_source($actor, $organization, $blocks ?? rt_blocks(), $meta);
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);
    app(KnowledgeIndexer::class)->index($source->refresh());
    app(ChunkEmbedder::class)->embedPending($source->id);

    return $source->refresh();
}

function rt_search(User $user, string $query, array $options = []): array
{
    return app(RetrievalService::class)->retrieve($user, new RetrievalRequest($query, ...$options));
}

it('returns the most relevant chunk first with source and page references', function () {
    $owner = User::factory()->organizational()->create();
    $source = rt_ready($owner, kn_org($owner));

    $results = rt_search($owner, 'sponsorship packages and naming rights');

    expect($results)->not->toBeEmpty()
        ->and($results[0]->heading)->toContain('Sponsorship')
        ->and($results[0]->sourceUuid)->toBe($source->uuid)
        ->and($results[0]->vectorRank)->not->toBeNull()
        ->and($results[0]->textRank)->not->toBeNull()
        ->and($results[0]->pageStart)->toBeGreaterThanOrEqual(1)
        ->and($results[0]->score)->toBeGreaterThan(0.0);
});

it('finds the right section for each question of a small golden set (recall@3)', function () {
    $owner = User::factory()->organizational()->create();
    rt_ready($owner, kn_org($owner));

    $golden = [
        'how do we price tickets and run the box office' => 'Ticketing',
        'insurance waivers and the risk register' => 'Risk',
        'naming rights for sponsors' => 'Sponsorship',
    ];

    foreach ($golden as $question => $expected) {
        $top = array_slice(rt_search($owner, $question), 0, 3);
        $headings = implode('|', array_map(fn ($e) => (string) $e->heading, $top));

        expect($headings)->toContain($expected);
    }
});

it('never leaks a private library to another tenant or to the system admin', function () {
    $ownerA = User::factory()->organizational()->create();
    $ownerB = User::factory()->organizational()->create();
    $admin = User::factory()->superAdmin()->create();
    rt_ready($ownerA, kn_org($ownerA, 'A'));
    kn_org($ownerB, 'B');

    expect(rt_search($ownerA, 'sponsorship packages'))->not->toBeEmpty()
        ->and(rt_search($ownerB, 'sponsorship packages'))->toBe([])
        ->and(rt_search($admin, 'sponsorship packages'))->toBe([]);
});

it('shares approved global sources with organizational users but not pending ones', function () {
    $admin = User::factory()->superAdmin()->create();
    $user = User::factory()->organizational()->create();
    kn_org($user);

    $pending = kn_source($admin, null, rt_blocks(), ['title' => 'Pending global']);
    app(KnowledgeIndexer::class)->index($pending->refresh());
    expect(rt_search($user, 'sponsorship packages'))->toBe([]);

    rt_ready($admin, null, rt_blocks(), ['title' => 'Approved global']);

    $results = rt_search($user, 'sponsorship packages');
    expect($results)->not->toBeEmpty()->and($results[0]->sourceTitle)->toBe('Approved global');
});

it('re-checks approval at query time even if stale chunks remain', function () {
    $owner = User::factory()->organizational()->create();
    $source = rt_ready($owner, kn_org($owner));
    expect(rt_search($owner, 'sponsorship packages'))->not->toBeEmpty();

    // دور زدن observer (query builder خام): chunkها می‌مانند ولی تأیید برداشته شده
    DB::table('knowledge_sources')->where('id', $source->id)->update(['review_status' => 'pending']);

    expect(rt_search($owner, 'sponsorship packages'))->toBe([]);
});

it('hides expired sources unless asked, and filters by authority', function () {
    $owner = User::factory()->organizational()->create();
    $source = rt_ready($owner, kn_org($owner));
    $source->update(['authority_level' => 'B', 'valid_until' => now()->subDay()->toDateString()]);

    expect(rt_search($owner, 'sponsorship packages'))->toBe([])
        ->and(rt_search($owner, 'sponsorship packages', ['includeExpired' => true]))->not->toBeEmpty()
        ->and(rt_search($owner, 'sponsorship packages', ['includeExpired' => true, 'authorities' => ['A']]))->toBe([])
        ->and(rt_search($owner, 'sponsorship packages', ['includeExpired' => true, 'authorities' => ['B']]))->not->toBeEmpty();
});

it('falls back to text-only search when the embedder is down', function () {
    $owner = User::factory()->organizational()->create();
    rt_ready($owner, kn_org($owner));

    app()->bind(EmbeddingClient::class, fn () => new class implements EmbeddingClient
    {
        public function embed(array $texts, string $kind = 'passage'): array
        {
            throw new EmbeddingException('embedder_unavailable');
        }

        public function model(): string
        {
            return 'down';
        }

        public function dimensions(): int
        {
            return 1024;
        }
    });

    $results = rt_search($owner, 'ticket pricing and box office');

    expect($results)->not->toBeEmpty()
        ->and($results[0]->vectorRank)->toBeNull()
        ->and($results[0]->textRank)->not->toBeNull()
        ->and(RetrievalLog::query()->latest('id')->first()->mode)->toBe('text');
});

it('logs every search and ignores blank queries and oversized limits', function () {
    $owner = User::factory()->organizational()->create();
    rt_ready($owner, kn_org($owner));

    expect(rt_search($owner, '   '))->toBe([])
        ->and(RetrievalLog::query()->count())->toBe(0);

    $results = rt_search($owner, 'event', ['limit' => 500]);
    $log = RetrievalLog::query()->first();

    expect(count($results))->toBeLessThanOrEqual((int) config('retrieval.search.max_limit'))
        ->and($log->user_id)->toBe($owner->id)
        ->and($log->result_count)->toBe(count($results))
        ->and($log->mode)->toBe('hybrid');
});

it('does not break on queries made of special characters', function () {
    $owner = User::factory()->organizational()->create();
    rt_ready($owner, kn_org($owner));

    expect(fn () => rt_search($owner, "!!! ' & | ( ) :* \\ ؟؟ sponsorship"))->not->toThrow(Throwable::class);
});
