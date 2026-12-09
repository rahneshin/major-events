<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiModule;
use App\Models\Event;
use App\Models\User;
use App\Services\Knowledge\Retrieval\Evidence;
use App\Services\Knowledge\Retrieval\RetrievalRequest;
use App\Services\Knowledge\Retrieval\RetrievalService;
use Throwable;

/**
 * بازیابی شواهد برای «هر ماژول جداگانه» با همان RetrievalService (Step 16)؛ یعنی همان قواعد tenant،
 * فقط منبع تأییدشده و پردازش‌شده، و هر چیزی که کاربر حق دیدنش را ندارد هرگز به مدل نمی‌رسد.
 */
final class EvidenceCollector
{
    public function __construct(private readonly RetrievalService $retrieval) {}

    /** @param  array<string, mixed>  $profile */
    public function collect(User $user, Event $event, AiModule $module, array $profile): EvidenceSet
    {
        $limit = max(1, (int) config('ai.retrieval.limit_per_module', 6));
        $query = $this->query($profile, $module);
        $items = [];
        $error = null;

        try {
            $items = $this->retrieval->retrieve($user, new RetrievalRequest($query, $limit + 4, topics: $module->topics()));

            if (count($items) < (int) config('ai.retrieval.min_with_topics', 2)) {
                $items = $this->merge($items, $this->retrieval->retrieve($user, new RetrievalRequest($query, $limit + 4)));
            }
        } catch (Throwable $e) {
            report($e);
            $error = 'retrieval_unavailable';
        }

        $kept = [];
        $excluded = 0;
        $maxChars = max(200, (int) config('ai.retrieval.max_chunk_chars', 1800));

        foreach ($items as $evidence) {
            if (InjectionGuard::looksLikeInjection($evidence->text) || InjectionGuard::looksLikeInjection((string) $evidence->heading)) {
                $excluded++;

                continue;
            }

            $kept[] = $this->sanitized($evidence, $maxChars);
        }

        return new EvidenceSet(array_slice($kept, 0, $limit), $excluded, $error);
    }

    /** @param  array<string, mixed>  $profile */
    private function query(array $profile, AiModule $module): string
    {
        return trim(implode(' ', array_filter([
            (string) ($profile['sport'] ?? ''),
            (string) ($profile['event_type'] ?? ''),
            $module->queryTerms(),
            (string) ($profile['main_goal']['label'] ?? ''),
        ])));
    }

    /**
     * @param  list<Evidence>  $primary
     * @param  list<Evidence>  $extra
     * @return list<Evidence>
     */
    private function merge(array $primary, array $extra): array
    {
        $byId = [];

        foreach ([...$primary, ...$extra] as $evidence) {
            $byId[$evidence->chunkId] ??= $evidence;
        }

        $merged = array_values($byId);
        usort($merged, fn (Evidence $a, Evidence $b) => $b->score <=> $a->score);

        return $merged;
    }

    private function sanitized(Evidence $e, int $maxChars): Evidence
    {
        return new Evidence(
            chunkId: $e->chunkId,
            sourceId: $e->sourceId,
            sourceUuid: $e->sourceUuid,
            sourceTitle: $e->sourceTitle,
            author: $e->author,
            year: $e->year,
            edition: $e->edition,
            authority: $e->authority,
            heading: $e->heading,
            pageStart: $e->pageStart,
            pageEnd: $e->pageEnd,
            text: InjectionGuard::neutralize(mb_substr($e->text, 0, $maxChars)),
            topics: $e->topics,
            score: $e->score,
            vectorRank: $e->vectorRank,
            textRank: $e->textRank,
        );
    }
}
