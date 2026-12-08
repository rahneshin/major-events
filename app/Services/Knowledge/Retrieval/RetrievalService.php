<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Retrieval;

use App\Enums\KnowledgeProcessingStatus;
use App\Enums\KnowledgeReviewStatus;
use App\Models\KnowledgeSource;
use App\Models\RetrievalLog;
use App\Models\User;
use App\Services\Knowledge\Contracts\EmbeddingClient;
use App\Services\Knowledge\Embedding\EmbeddingException;
use App\Support\Knowledge\TextCleaner;
use App\Support\Knowledge\VectorLiteral;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * جست‌وجوی ترکیبی (برداری + متنی) با ادغام RRF و فیلترهای ایمنی.
 *
 * قواعد سخت:
 *  - فقط منابعِ «تأییدشده + پردازش‌شده + حذف‌نشده» که کاربر طبق `visibleTo` (tenant و entitlement) می‌بیند.
 *  - منبع منقضی (valid_until گذشته) مگر با includeExpired حذف می‌شود.
 *  - اگر embedder در دسترس نباشد، جست‌وجو به حالت «فقط متنی» تنزل می‌کند (mode=text).
 *  - فقط داده برمی‌گرداند؛ تصمیم و پاسخ‌سازی با لایه‌ی بالاتر (Prompt Composer) است.
 */
final class RetrievalService
{
    public function __construct(private readonly EmbeddingClient $embedder) {}

    /** @return list<Evidence> */
    public function retrieve(User $user, RetrievalRequest $request): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RetrievalUnavailableException('pgvector_required');
        }

        $started = microtime(true);
        $query = TextCleaner::clean(mb_substr($request->query, 0, (int) config('retrieval.search.max_query_chars', 500)));

        if ($query === '') {
            return [];
        }

        $limit = max(1, min($request->limit, (int) config('retrieval.search.max_limit', 20)));
        $sourceIds = $this->allowedSourceIds($user, $request);
        $mode = 'hybrid';
        $evidence = [];

        if ($sourceIds !== []) {
            $vector = null;

            try {
                $vector = $this->embedder->embed([$query], 'query')[0] ?? null;
            } catch (EmbeddingException) {
                $mode = 'text';
            }

            $evidence = $this->search($query, $vector, $sourceIds, $request, $limit);
        }

        $this->log($user, $request, $query, $mode, $evidence, $started);

        return $evidence;
    }

    /** @return list<int> */
    public function allowedSourceIds(User $user, RetrievalRequest $request): array
    {
        $query = KnowledgeSource::query()
            ->visibleTo($user)
            ->where('review_status', KnowledgeReviewStatus::Approved->value)
            ->where('processing_status', KnowledgeProcessingStatus::Processed->value);

        if (! $request->includeExpired) {
            $query->where(function ($inner) {
                $inner->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
            });
        }

        if ($request->language !== null) {
            $query->where('language', $request->language);
        }

        if ($request->jurisdiction !== null) {
            $query->where('jurisdiction', $request->jurisdiction);
        }

        if ($request->authorities !== []) {
            $query->whereIn('authority_level', $request->authorities);
        }

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<float>|null  $vector
     * @param  list<int>  $sourceIds
     * @return list<Evidence>
     */
    private function search(string $query, ?array $vector, array $sourceIds, RetrievalRequest $request, int $limit): array
    {
        $candidates = max($limit, (int) config('retrieval.search.candidates', 40));
        $k = (int) config('retrieval.search.rrf_k', 60);
        $config = preg_replace('/[^a-z_]/', '', (string) config('retrieval.search.fts_config', 'simple')) ?: 'simple';
        $tsQuery = $this->tsQuery($query);

        $in = implode(',', array_fill(0, count($sourceIds), '?'));
        $topicSql = '';
        $topicBindings = [];

        if ($request->topics !== []) {
            $topicSql = ' AND jsonb_exists_any(c.topic_tags, ARRAY[' . implode(',', array_fill(0, count($request->topics), '?')) . ']::text[])';
            $topicBindings = array_values($request->topics);
        }

        $parts = [];
        $bindings = [];

        if ($vector !== null) {
            $literal = VectorLiteral::from($vector);
            $parts[] = "vec AS (
                SELECT c.id, ROW_NUMBER() OVER (ORDER BY c.embedding <=> ?::vector) AS r
                FROM knowledge_chunks c
                WHERE c.embedding IS NOT NULL AND c.knowledge_source_id IN ({$in}){$topicSql}
                ORDER BY c.embedding <=> ?::vector
                LIMIT ?
            )";
            array_push($bindings, $literal, ...$sourceIds, ...$topicBindings, ...[$literal, $candidates]);
        }

        if ($tsQuery !== '') {
            $parts[] = "fts AS (
                SELECT c.id, ROW_NUMBER() OVER (ORDER BY ts_rank_cd(c.tsv, q.query) DESC, c.id) AS r
                FROM knowledge_chunks c, to_tsquery('{$config}', ?) AS q(query)
                WHERE c.tsv @@ q.query AND c.knowledge_source_id IN ({$in}){$topicSql}
                ORDER BY ts_rank_cd(c.tsv, q.query) DESC, c.id
                LIMIT ?
            )";
            array_push($bindings, $tsQuery, ...$sourceIds, ...$topicBindings, ...[$candidates]);
        }

        if ($parts === []) {
            return [];
        }

        $union = [];

        if ($vector !== null) {
            $union[] = "SELECT id, r, 'v' AS src FROM vec";
        }

        if ($tsQuery !== '') {
            $union[] = "SELECT id, r, 'f' AS src FROM fts";
        }

        $parts[] = 'fused AS (
            SELECT id,
                   SUM(1.0 / (CAST(? AS integer) + r)) AS score,
                   MIN(r) FILTER (WHERE src = \'v\') AS vector_rank,
                   MIN(r) FILTER (WHERE src = \'f\') AS text_rank
            FROM (' . implode(' UNION ALL ', $union) . ') u
            GROUP BY id
        )';
        $bindings[] = $k;

        $sql = 'WITH ' . implode(",\n", $parts) . '
            SELECT c.id, c.knowledge_source_id, c.heading_path, c.page_start, c.page_end, c.text, c.topic_tags,
                   f.score, f.vector_rank, f.text_rank
            FROM fused f JOIN knowledge_chunks c ON c.id = f.id
            ORDER BY f.score DESC
            LIMIT ?';
        $bindings[] = $limit * 3;

        $rows = DB::select($sql, $bindings);

        if ($rows === []) {
            return [];
        }

        $sources = KnowledgeSource::query()
            ->whereIn('id', array_unique(array_map(fn ($row) => (int) $row->knowledge_source_id, $rows)))
            ->get()
            ->keyBy('id');
        $weights = (array) config('retrieval.search.authority_weights', []);
        $evidence = [];

        foreach ($rows as $row) {
            $source = $sources->get((int) $row->knowledge_source_id);

            if ($source === null) {
                continue;
            }

            $authority = $source->authority_level?->value;
            $weight = (float) ($weights[$authority ?? 'unknown'] ?? 1.0);
            $topics = is_string($row->topic_tags) ? (array) json_decode($row->topic_tags, true) : [];

            $evidence[] = new Evidence(
                chunkId: (int) $row->id,
                sourceId: (int) $source->id,
                sourceUuid: (string) $source->uuid,
                sourceTitle: (string) $source->title,
                author: $source->author,
                year: $source->year,
                edition: $source->edition,
                authority: $authority,
                heading: $row->heading_path,
                pageStart: (int) $row->page_start,
                pageEnd: (int) $row->page_end,
                text: (string) $row->text,
                topics: array_values(array_map('strval', $topics)),
                score: (float) $row->score * $weight,
                vectorRank: $row->vector_rank !== null ? (int) $row->vector_rank : null,
                textRank: $row->text_rank !== null ? (int) $row->text_rank : null,
            );
        }

        usort($evidence, fn (Evidence $a, Evidence $b) => $b->score <=> $a->score);

        return array_slice($evidence, 0, $limit);
    }

    /** پرسمان OR از واژه‌های حروف/عدد؛ فاقد کاراکتر خاص tsquery است. */
    private function tsQuery(string $query): string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($query), $matches);
        $tokens = [];

        foreach ($matches[0] as $token) {
            $tokens[mb_substr($token, 0, 40)] = true;

            if (count($tokens) >= 24) {
                break;
            }
        }

        return implode(' | ', array_keys($tokens));
    }

    /** @param  list<Evidence>  $evidence */
    private function log(User $user, RetrievalRequest $request, string $query, string $mode, array $evidence, float $started): void
    {
        if (! config('retrieval.log_queries')) {
            return;
        }

        try {
            RetrievalLog::query()->create([
                'user_id' => $user->id,
                'query' => mb_substr($query, 0, 600),
                'filters' => $request->filters(),
                'results' => array_map(fn (Evidence $e) => [
                    'chunk_id' => $e->chunkId,
                    'source_id' => $e->sourceId,
                    'score' => round($e->score, 6),
                    'vector_rank' => $e->vectorRank,
                    'text_rank' => $e->textRank,
                ], $evidence),
                'result_count' => count($evidence),
                'mode' => $mode,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        } catch (Throwable $e) {
            report($e); // خطای لاگ هرگز جست‌وجو را نمی‌شکند
        }
    }
}
